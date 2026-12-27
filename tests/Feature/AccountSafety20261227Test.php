<?php

namespace Tests\Feature;

use App\Models\ContactMessage;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\PushSubscription;
use App\Models\Setting;
use App\Services\SmsService;
use App\Services\WebPushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Tests\TestCase;

/**
 * Account safety fixes from the site review of 2026-12-27.
 *
 * One idea runs through most of it: a customer row is found by its phone
 * number, checkout takes any number as free text, and registration never
 * checked a number or an email. So nothing typed at a guest checkout may
 * become a key to the account, and an account that has not proven its number
 * is not shown the orders a guest placed on it.
 */
class AccountSafety20261227Test extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '01712345678';

    private int $serial = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();   // order SMS / email / Meta are not what is tested here
    }

    private function product(): Product
    {
        $n = ++$this->serial;

        return Product::create(['name' => 'Mohor Ring '.$n, 'slug' => 'mohor-ring-'.$n, 'status' => 'published',
            'price' => 1000, 'manage_stock' => true, 'stock_quantity' => 9, 'in_stock' => true]);
    }

    /** Put one piece in the bag and place the order, as whoever the session is. */
    private function checkout(array $with = []): Order
    {
        $this->post('/cart/add/'.$this->product()->slug, ['qty' => 1])->assertRedirect();
        $this->post('/checkout', $with + ['name' => 'Rima', 'phone' => self::PHONE, 'address' => '12 Lake Road, Dhaka', 'is_inside_dhaka' => 1])
            ->assertSessionHasNoErrors();

        return Order::withHeld()->latest('id')->firstOrFail();
    }

    /** An order written straight to the table, for the cases a checkout would be noise in. */
    private function order(Customer $customer, ?bool $signedIn, string $number): Order
    {
        $order = Order::create([
            'order_number' => $number, 'customer_id' => $customer->id, 'customer_name' => 'Rima Akter',
            'customer_phone' => $customer->phone, 'shipping_address' => '12 Lake Road, Dhaka',
            'subtotal' => 1000, 'total' => 1080, 'status' => 'processing',
        ]);
        $order->forceFill(['placed_signed_in' => $signedIn])->save();

        return $order;
    }

    /** The next request comes from a different browser: nobody signed in, empty session. */
    private function anotherBrowser(): void
    {
        auth('customer')->logout();
        $this->app['auth']->forgetGuards();
        $this->flushSession();
    }

    private function signIn(Customer $customer): void
    {
        $this->anotherBrowser();
        $this->actingAs($customer->fresh(), 'customer');
    }

    private function member(array $extra = []): Customer
    {
        return Customer::create($extra + ['name' => 'Member', 'phone' => self::PHONE, 'password' => 'member-pass']);
    }

    private function proven(Customer $customer): Customer
    {
        $customer->forceFill(['phone_verified_at' => now()])->save();

        return $customer;
    }

    private function smsThatWorks(?string &$text): void
    {
        $sms = Mockery::mock(SmsService::class)->makePartial();
        $sms->shouldReceive('isEnabled')->andReturn(true);
        $sms->shouldReceive('send')->andReturnUsing(function ($to, $message) use (&$text) {
            $text = $message;

            return true;
        });
        $this->app->instance(SmsService::class, $sms);
    }

    private function codeFor(string $phone): string
    {
        $text = '';
        $this->smsThatWorks($text);
        $this->post(route('customer.password.send'), ['phone' => $phone])->assertSessionHasNoErrors();
        preg_match('/\b\d{6}\b/', (string) $text, $m);

        return $m[0];
    }

    // ── A. A guest checkout never writes an email onto a customer ────────────

    public function test_a_guest_order_does_not_put_its_email_on_an_existing_customer(): void
    {
        $owner = Customer::create(['name' => 'Rima', 'phone' => self::PHONE]);

        $order = $this->checkout(['email' => 'stranger@example.com']);

        $this->assertNull($owner->fresh()->email);
        $this->assertSame($owner->id, $order->customer_id);
        $this->assertSame('stranger@example.com', $order->customer_email);
    }

    public function test_a_new_guest_customer_has_no_email_and_the_order_keeps_it(): void
    {
        $order = $this->checkout(['email' => 'rima@example.com']);

        $this->assertNull(Customer::where('phone', self::PHONE)->sole()->email);
        $this->assertSame('rima@example.com', $order->customer_email);
        $this->assertFalse($order->placed_signed_in);
    }

    public function test_a_members_own_email_is_left_alone_by_her_checkout(): void
    {
        $member = $this->member(['email' => 'own@example.com']);
        $this->signIn($member);

        $order = $this->checkout(['email' => 'other@example.com']);

        $this->assertSame('own@example.com', $member->fresh()->email);
        $this->assertTrue($order->placed_signed_in);
    }

    // ── B. Google does not land in an account somebody else set up ───────────

    private function googleSignIn(string $email)
    {
        Setting::put('integrations', ['google_client_id' => 'id', 'google_client_secret' => 'secret', 'google_login_enabled' => true]);
        config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret']);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 't']),
            'www.googleapis.com/*' => Http::response(['sub' => 'g-1', 'email' => $email, 'email_verified' => true, 'name' => 'Rima']),
        ]);

        return $this->withSession(['google_oauth_state' => 's'])->get(route('customer.google.callback', ['state' => 's', 'code' => 'c']));
    }

    public function test_google_takes_an_account_registered_with_her_email_away_from_whoever_made_it(): void
    {
        // A stranger registers with her Gmail and a password of his own.
        $this->post(route('customer.register.post'), [
            'name' => 'Not Rima', 'phone' => self::PHONE, 'email' => 'rima@gmail.com',
            'password' => 'stranger-pass', 'password_confirmation' => 'stranger-pass',
        ])->assertRedirect(route('account'));
        $account = Customer::where('email', 'rima@gmail.com')->sole();
        $account->forceFill(['remember_token' => 'kept-by-the-stranger'])->save();
        $this->assertNull($account->email_verified_at);
        $this->anotherBrowser();

        $this->googleSignIn('rima@gmail.com')->assertRedirect(route('account'));

        $this->assertAuthenticatedAs($account, 'customer');
        $account->refresh();
        $this->assertFalse(Hash::check('stranger-pass', $account->password));
        // Signing her in writes a new one; the cookie he kept no longer matches.
        $this->assertNotSame('kept-by-the-stranger', $account->remember_token);
        $this->assertNotNull($account->email_verified_at);
        $this->assertSame('g-1', $account->google_id);

        // His password opens nothing any more.
        $this->anotherBrowser();
        $this->post(route('customer.login.post'), ['phone' => self::PHONE, 'password' => 'stranger-pass'])
            ->assertSessionHasErrors('phone');
        $this->assertGuest('customer');
    }

    public function test_google_leaves_the_password_alone_once_the_email_is_proven(): void
    {
        $member = $this->member(['email' => 'rima@gmail.com']);
        $member->forceFill(['email_verified_at' => now()])->save();

        $this->googleSignIn('rima@gmail.com');

        $this->assertAuthenticatedAs($member, 'customer');
        $this->assertTrue(Hash::check('member-pass', $member->fresh()->password));
    }

    public function test_a_new_google_account_starts_with_its_email_proven(): void
    {
        $this->googleSignIn('new@gmail.com');

        $this->assertNotNull(Customer::where('email', 'new@gmail.com')->sole()->email_verified_at);
    }

    public function test_a_reset_link_that_came_back_proves_the_email(): void
    {
        $member = $this->member(['email' => 'rima@example.com']);
        Cache::put('pwreset:'.hash('sha256', 'tok'), 'rima@example.com', now()->addMinutes(60));

        $this->post(route('customer.password.email.update'), [
            'token' => 'tok', 'email' => 'rima@example.com', 'password' => 'new-secret', 'password_confirmation' => 'new-secret',
        ])->assertRedirect(route('account'));

        $this->assertNotNull($member->fresh()->email_verified_at);
        // A link proves the inbox, not the phone.
        $this->assertNull($member->fresh()->phone_verified_at);
    }

    // ── C. Guest orders stay out of an account that has not proven the number ─

    public function test_a_guest_order_is_not_shown_to_whoever_registered_her_number_first(): void
    {
        // The stranger registers her number before she has ever ordered.
        $this->post(route('customer.register.post'), [
            'name' => 'Not Rima', 'phone' => self::PHONE, 'password' => 'stranger-pass', 'password_confirmation' => 'stranger-pass',
        ])->assertRedirect(route('account'));
        $stranger = Customer::where('phone', self::PHONE)->sole();
        $this->assertNull($stranger->phone_verified_at);

        // She orders as a guest, from her own browser.
        $this->anotherBrowser();
        $order = $this->checkout();
        $this->assertSame($stranger->id, $order->customer_id);
        $this->assertFalse($order->placed_signed_in);
        // Her own browser still opens her thank-you page.
        $this->get(route('order.confirmation', $order->order_number))->assertOk();

        // Back in his account: no list row, no detail page, no reorder, no thank-you page.
        $this->signIn($stranger);
        $this->get(route('account.orders'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Account/Orders')->has('orders.data', 0)->where('guestOrdersHidden', true));
        $this->get(route('account.order', $order->order_number))->assertNotFound();
        $this->post(route('account.reorder', $order->order_number))->assertNotFound();
        $this->get(route('order.confirmation', $order->order_number))->assertRedirect(route('track'));
        $this->get(route('account'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('orders', 0)->where('customer.totalOrders', 0)->where('customer.totalSpentText', money(0)));

        // The signed link from her invoice email is untouched by any of this.
        $this->anotherBrowser();
        $this->get(\Illuminate\Support\Facades\URL::signedRoute('order.confirmation', ['orderNumber' => $order->order_number]))->assertOk();
    }

    public function test_the_review_page_and_the_assistant_follow_the_same_rule(): void
    {
        $stranger = Customer::create(['name' => 'Stranger', 'phone' => '01711000999', 'password' => 'secret-pass']);
        $order = Order::create([
            'order_number' => 'NC-GUEST-REVIEW', 'customer_id' => $stranger->id, 'customer_name' => 'Real Owner',
            'customer_phone' => '01711000999', 'shipping_address' => 'House 1',
            'subtotal' => 500, 'total' => 500, 'status' => 'delivered',
        ]);
        $order->forceFill(['placed_signed_in' => false])->saveQuietly();

        $this->actingAs($stranger, 'customer');

        // The review invitation shows the order's pieces and takes a review in her name.
        $this->get(route('order.review', $order->order_number))->assertRedirect(route('track'));

        // What the chat assistant is told about, and may read out to, this account.
        $assistant = app(\App\Services\Ai\AssistantService::class);
        $mine = (new \ReflectionMethod($assistant, 'myOrders'))->invoke($assistant);
        $this->assertSame(0, $mine['count']);
    }

    public function test_an_order_placed_while_signed_in_shows_in_the_account(): void
    {
        $member = $this->member();   // number not proven
        $this->signIn($member);

        $order = $this->checkout();

        $this->assertTrue($order->placed_signed_in);
        $this->signIn($member);      // a later visit, not the browser that placed it
        $this->get(route('account.orders'))->assertInertia(fn (Assert $page) => $page
            ->has('orders.data', 1)->where('orders.data.0.number', $order->order_number));
        $this->get(route('account.order', $order->order_number))->assertOk();
        $this->get(route('order.confirmation', $order->order_number))->assertOk();
    }

    public function test_a_member_from_before_still_sees_guest_orders_and_older_ones(): void
    {
        $member = $this->proven($this->member());
        $guest = $this->order($member, false, 'AS-1');
        $before = $this->order($member, null, 'AS-2');

        $this->signIn($member);

        $this->get(route('account.orders'))->assertInertia(fn (Assert $page) => $page
            ->has('orders.data', 2)->where('guestOrdersHidden', false));
        $this->get(route('account.order', $guest->order_number))->assertOk();
        $this->get(route('order.confirmation', $before->order_number))->assertOk();
    }

    public function test_an_unproven_account_keeps_orders_from_before_and_its_own(): void
    {
        $member = $this->member();
        $this->order($member, false, 'AS-1');
        $this->order($member, null, 'AS-2');
        $this->order($member, true, 'AS-3');

        $this->assertEqualsCanonicalizing(['AS-2', 'AS-3'], $member->visibleOrders()->pluck('order_number')->all());
        $this->assertFalse($member->canSee(Order::where('order_number', 'AS-1')->sole()));
        $this->assertTrue($member->canSee(Order::where('order_number', 'AS-3')->sole()));
        // Never somebody else's, proven or not.
        $other = $this->proven(Customer::create(['name' => 'Other', 'phone' => '01812345678', 'password' => 'x-pass-x']));
        $this->assertFalse($other->canSee(Order::where('order_number', 'AS-3')->sole()));
    }

    public function test_a_code_that_arrived_by_sms_proves_the_number_and_the_order_appears(): void
    {
        $member = $this->member();
        $hidden = $this->order($member, false, 'AS-1');
        $this->signIn($member);
        $this->get(route('account.order', $hidden->order_number))->assertNotFound();

        $this->anotherBrowser();
        $code = $this->codeFor(self::PHONE);
        $this->post(route('customer.password.update'), [
            'phone' => self::PHONE, 'otp' => $code, 'password' => 'new-secret', 'password_confirmation' => 'new-secret',
        ])->assertRedirect(route('account'));

        $this->assertNotNull($member->fresh()->phone_verified_at);
        $this->get(route('account.order', $hidden->order_number))->assertOk();
        $this->get(route('account.orders'))->assertInertia(fn (Assert $page) => $page
            ->has('orders.data', 1)->where('guestOrdersHidden', false));
    }

    public function test_changing_the_number_or_email_in_the_profile_unproves_it(): void
    {
        $member = $this->proven($this->member(['email' => 'rima@example.com']));
        $member->forceFill(['email_verified_at' => now()])->save();
        $this->signIn($member);

        // Saving the same details changes nothing.
        $this->patch(route('account.profile.update'), ['name' => 'Rima', 'phone' => '+880 1712-345678', 'email' => 'rima@example.com'])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($member->fresh()->phone_verified_at);
        $this->assertNotNull($member->fresh()->email_verified_at);

        $this->patch(route('account.profile.update'), ['name' => 'Rima', 'phone' => '01812345678', 'email' => 'new@example.com'])
            ->assertSessionHasNoErrors();

        $member->refresh();
        $this->assertSame('01812345678', $member->phone);
        $this->assertNull($member->phone_verified_at);
        $this->assertNull($member->email_verified_at);
    }

    public function test_ordering_on_a_regulars_number_does_not_let_a_stranger_claim_her_account(): void
    {
        $regular = Customer::create(['name' => 'Rima Akter', 'phone' => self::PHONE]);
        $regular->forceFill(['created_at' => now()->subMonths(3)])->save();
        $this->order($regular, false, 'AS-1');

        // The stranger places one order on her number, then asks for the account.
        $order = $this->checkout();
        $this->post(route('order.claim', $order->order_number), ['password' => 'stranger-pass', 'password_confirmation' => 'stranger-pass'])
            ->assertRedirect(route('customer.login'));

        $this->assertNull($regular->fresh()->password);
        $this->assertGuest('customer');
    }

    public function test_an_account_made_from_a_first_order_shows_that_order_only(): void
    {
        $order = $this->checkout();

        $this->post(route('order.claim', $order->order_number), ['password' => 'secret-pass', 'password_confirmation' => 'secret-pass'])
            ->assertRedirect(route('account'));

        $account = Customer::where('phone', self::PHONE)->sole();
        $this->assertNull($account->phone_verified_at);   // ordering proves nothing about the number
        $later = $this->order($account, false, 'AS-9');   // a guest order on it afterwards

        $this->signIn($account);
        $this->get(route('account.order', $order->order_number))->assertOk();
        $this->get(route('account.order', $later->order_number))->assertNotFound();
    }

    public function test_the_migration_keeps_todays_members_as_they_are_and_marks_guest_rows(): void
    {
        $member = $this->member();
        $google = Customer::create(['name' => 'G', 'phone' => '01812345678', 'email' => 'g@gmail.com', 'google_id' => 'g-9']);
        $guest = Customer::create(['name' => 'Guest', 'phone' => '01912345678']);
        foreach ([[$member, 'AS-1'], [$google, 'AS-2'], [$guest, 'AS-3']] as [$customer, $number]) {
            $this->order($customer, null, $number);
        }

        // As the tables stand before the migration: no order column, nobody proven.
        Schema::table('orders', fn ($table) => $table->dropColumn('placed_signed_in'));
        (require database_path('migrations/2026_12_27_210000_account_safety_confirmed_contacts_and_order_origin.php'))->up();

        $this->assertNotNull($member->fresh()->phone_verified_at);
        $this->assertNull($google->fresh()->phone_verified_at);
        $this->assertNull($guest->fresh()->phone_verified_at);

        $flags = DB::table('orders')->orderBy('order_number')->pluck('placed_signed_in', 'order_number')->all();
        $this->assertNull($flags['AS-1']);              // a member's: from before, shown
        $this->assertNull($flags['AS-2']);              // a Google account's: the same
        $this->assertSame(0, (int) $flags['AS-3']);     // a checkout-only row's: a guest order
        $this->assertNotNull($flags['AS-3']);

        // Anything written without saying so counts as "not placed by the account".
        $manual = Order::create(['order_number' => 'AS-4', 'customer_id' => $member->id, 'customer_name' => 'M',
            'customer_phone' => self::PHONE, 'shipping_address' => 'Dhaka', 'subtotal' => 1, 'total' => 1, 'status' => 'processing']);
        $this->assertFalse($manual->fresh()->placed_signed_in);
    }

    public function test_a_changed_password_signs_other_browsers_out_of_the_account(): void
    {
        $member = $this->member();
        $this->post(route('customer.login.post'), ['phone' => self::PHONE, 'password' => 'member-pass'])->assertRedirect(route('account'));
        $this->get(route('account.orders'))->assertOk();

        // The password is replaced elsewhere (a reset, or Google taking the account back).
        $member->forceFill(['password' => 'replaced-elsewhere'])->save();
        $this->app['auth']->forgetGuards();

        $this->get(route('account.orders'))->assertRedirect(route('customer.login'));
        $this->assertGuest('customer');
    }

    // ── D. Password reset ────────────────────────────────────────────────────

    public function test_a_sixth_guess_is_refused_even_when_it_is_right(): void
    {
        $this->member();
        $code = $this->codeFor(self::PHONE);
        $wrong = $code === '000000' ? '111111' : '000000';
        $try = fn (string $otp) => $this->post(route('customer.password.update'), [
            'phone' => self::PHONE, 'otp' => $otp, 'password' => 'new-secret', 'password_confirmation' => 'new-secret',
        ]);

        foreach (range(1, 5) as $n) {
            $try($wrong)->assertSessionHas('error', 'Incorrect code. Please try again.');
        }
        $this->assertSame(5, (int) Cache::get('pwotp:'.self::PHONE.':tries'));

        $try($code)->assertSessionHas('error', 'Code expired or too many attempts. Please request a new code.');
        $this->assertGuest('customer');
        $this->assertNull(Cache::get('pwotp:'.self::PHONE));
    }

    public function test_an_attempt_is_counted_before_its_code_is_checked(): void
    {
        $member = $this->member();
        $code = $this->codeFor(self::PHONE);
        // Five guesses already took their numbers and are still being checked:
        // this one arrives beside them and must not be let through.
        Cache::put('pwotp:'.self::PHONE.':tries', 5, now()->addMinutes(10));

        $this->post(route('customer.password.update'), [
            'phone' => self::PHONE, 'otp' => $code, 'password' => 'new-secret', 'password_confirmation' => 'new-secret',
        ])->assertSessionHas('error');

        $this->assertGuest('customer');
        $this->assertTrue(Hash::check('member-pass', $member->fresh()->password));
    }

    public function test_a_wrong_guess_never_rewrites_the_waiting_code(): void
    {
        $this->member();
        $code = $this->codeFor(self::PHONE);
        $before = Cache::get('pwotp:'.self::PHONE);

        $this->post(route('customer.password.update'), [
            'phone' => self::PHONE, 'otp' => $code === '000000' ? '111111' : '000000', 'password' => 'new-secret', 'password_confirmation' => 'new-secret',
        ]);

        // The count lives in its own key, so two guesses cannot overwrite each other's.
        $this->assertSame($before, Cache::get('pwotp:'.self::PHONE));
        $this->assertArrayNotHasKey('tries', $before);

        // A fresh code starts a fresh count.
        $this->codeFor(self::PHONE);
        $this->assertSame(0, (int) Cache::get('pwotp:'.self::PHONE.':tries'));
    }

    public function test_with_sms_off_the_page_says_so_and_no_code_is_pretended(): void
    {
        $this->member();
        Setting::put('theme', ['whatsapp_number' => '01711000000']);
        $said = "We can't send codes by text right now. Message us on WhatsApp and we'll help you get back in.";

        $this->get(route('customer.password.forgot'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Auth/ForgotPassword')
            ->where('smsAvailable', false)
            ->where('emailAvailable', false)   // the test mailer delivers nothing either
            ->where('noSmsText', $said)
            ->where('help.label', 'Message us on WhatsApp')
            ->where('help.url', fn ($url) => str_starts_with($url, 'https://wa.me/8801711000000?text=')));

        // The same answer for a number with an account and one without.
        foreach ([self::PHONE, '01999999999'] as $phone) {
            $this->post(route('customer.password.send'), ['phone' => $phone])
                ->assertRedirect(route('customer.password.forgot'))
                ->assertSessionHas('error', $said);
            $this->assertNull(Cache::get('pwotp:'.$phone));
        }
        $this->assertDatabaseCount('sms_logs', 0);
    }

    public function test_with_sms_on_the_page_offers_the_code(): void
    {
        $text = '';
        $this->smsThatWorks($text);

        $this->get(route('customer.password.forgot'))->assertInertia(fn (Assert $page) => $page->where('smsAvailable', true));
    }

    public function test_a_reset_email_is_not_pretended_when_no_email_can_leave(): void
    {
        $this->member(['email' => 'rima@example.com']);
        Mail::fake();

        config(['mail.default' => 'log']);
        foreach (['rima@example.com', 'nobody@example.com'] as $email) {
            $this->post(route('customer.password.email'), ['email' => $email])
                ->assertSessionHas('error', "We can't send reset emails right now. Message us on WhatsApp and we'll help you get back in.");
        }
        Mail::assertNothingSent();

        config(['mail.default' => 'smtp']);
        $this->post(route('customer.password.email'), ['email' => 'rima@example.com'])->assertSessionHas('success');
        Mail::assertSent(\App\Mail\CustomerPasswordResetMail::class);
    }

    // ── E. Web push: the server only ever posts to a real push service ───────

    private function subscription(string $endpoint): array
    {
        return ['endpoint' => $endpoint, 'keys' => ['p256dh' => 'k', 'auth' => 'a']];
    }

    public function test_only_real_push_services_are_accepted(): void
    {
        $refused = [
            'http://127.0.0.1:6379/x',
            'https://evil.example/x',
            'https://127.0.0.1/x',
            'http://fcm.googleapis.com/fcm/send/abc',                // not https
            'https://fcm.googleapis.com@evil.example/x',             // names evil.example
            'https://fcm.googleapis.com.evil.example/x',
            'https://evilfcm.googleapis.com/x',
            'https://fcm.googleapis.com:8443/x',
            'https://notify.windows.com.evil.example/x',
            'https://push.services.mozilla.com.evil.example/x',
            'gopher://fcm.googleapis.com/x',
            'https://fcm.googleapis.com\\@evil.example/x',
            "https://fcm.googleapis.com/x\r\nHost: evil.example",
        ];
        foreach ($refused as $endpoint) {
            $this->assertFalse(WebPushService::allowedEndpoint($endpoint), $endpoint);
        }
        foreach (['http://127.0.0.1:6379/x', 'https://evil.example/x'] as $endpoint) {
            $this->postJson(route('push.subscribe'), $this->subscription($endpoint))
                ->assertStatus(422)->assertJsonValidationErrors('endpoint');
        }
        $this->assertDatabaseCount('push_subscriptions', 0);

        $accepted = [
            'https://fcm.googleapis.com/fcm/send/dQw4w9:APA91bF',
            'https://updates.push.services.mozilla.com/wpush/v2/gAAAA',
            'https://wns2-sg2p.notify.windows.com/w/?token=BQYAAAD',
            'https://web.push.apple.com/QGuS3',
            'https://api.push.apple.com/3/device/abc',
        ];
        foreach ($accepted as $endpoint) {
            $this->assertTrue(WebPushService::allowedEndpoint($endpoint), $endpoint);
        }
        $this->postJson(route('push.subscribe'), $this->subscription($accepted[0]))->assertOk();
        $this->assertSame($accepted[0], PushSubscription::sole()->endpoint);
    }

    public function test_a_members_subscribe_route_checks_the_address_and_keeps_five_devices(): void
    {
        $member = $this->member();
        $this->signIn($member);

        $this->postJson(route('account.push.subscribe'), $this->subscription('https://evil.example/x'))->assertStatus(422);

        // A staff device on the same account is not hers to count or lose.
        $staff = 'https://fcm.googleapis.com/fcm/send/staff';
        PushSubscription::create(['customer_id' => $member->id, 'audience' => 'admin', 'endpoint' => $staff,
            'endpoint_hash' => PushSubscription::hashFor($staff), 'p256dh' => 'k', 'auth' => 'a', 'last_used_at' => now()->subYear()]);

        foreach (range(1, 7) as $n) {
            $this->travel(1)->minutes();
            $this->postJson(route($n % 2 ? 'account.push.subscribe' : 'push.subscribe'), $this->subscription('https://fcm.googleapis.com/fcm/send/device-'.$n))->assertOk();
        }

        $kept = PushSubscription::customers()->where('customer_id', $member->id)->pluck('endpoint')
            ->map(fn ($e) => (int) substr($e, strrpos($e, '-') + 1))->sort()->values()->all();
        $this->assertSame([3, 4, 5, 6, 7], $kept);
        $this->assertTrue(PushSubscription::admins()->where('endpoint', $staff)->exists());
    }

    public function test_a_stored_address_that_is_not_a_push_service_is_dropped_not_called(): void
    {
        $push = app(WebPushService::class);
        $keys = $push->generateKeys();
        Setting::put('webpush_enabled', true);
        Setting::put('webpush_public_key', $keys['public']);
        Setting::put('webpush_private_key', $keys['private']);
        $this->assertTrue($push->ready());

        $endpoint = 'http://127.0.0.1:6379/x';
        $row = PushSubscription::create(['endpoint' => $endpoint, 'endpoint_hash' => PushSubscription::hashFor($endpoint), 'p256dh' => 'k', 'auth' => 'a']);

        $status = $push->send($row, ['title' => 'Hello']);

        $this->assertSame(410, $status);
        $this->assertTrue($push->shouldPrune($status));
        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    // ── F. The contact form has a limit ──────────────────────────────────────

    public function test_the_contact_form_takes_five_messages_in_ten_minutes(): void
    {
        $send = fn () => $this->post(route('page.contact.submit'), ['name' => 'Rima', 'message' => 'Hello']);

        foreach (range(1, 5) as $n) {
            $send()->assertSessionHas('success');
        }
        $send()->assertStatus(429);
        $this->assertSame(5, ContactMessage::count());

        $this->travel(11)->minutes();
        $send()->assertSessionHas('success');
    }
}
