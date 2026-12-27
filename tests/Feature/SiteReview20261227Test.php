<?php

namespace Tests\Feature;

use App\Actions\TransitionOrderStatus;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Review;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use App\Services\SmsService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

/** Fixes from the site-wide review of 2026-12-27. Pictures: MediaUsageTest. */
class SiteReview20261227Test extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::firstOrCreate(['email' => 'sr@b.test'], ['name' => 'Admin', 'password' => 'secret123', 'role' => 'admin']);
    }

    private function product(array $extra = []): Product
    {
        return Product::create($extra + ['name' => 'Mohor Ring', 'slug' => 'mohor-ring', 'status' => 'published', 'price' => 1000,
            'manage_stock' => true, 'stock_quantity' => 5, 'in_stock' => true]);
    }

    // ── Deleted orders give back what they were paid with ────────────────────

    /** An order of ৳1,000 part-paid with ৳200 of credit and 100 points, both already spent. */
    private function partPaidOrder(string $status = 'confirmed'): Order
    {
        $product = $this->product();
        $customer = Customer::create(['name' => 'Rima', 'phone' => '01712345678']);
        $order = Order::create([
            'order_number' => 'SR-1', 'customer_id' => $customer->id, 'customer_name' => 'Rima', 'customer_phone' => '01712345678',
            'shipping_address' => 'Dhaka', 'subtotal' => 1000, 'total' => 700, 'status' => $status,
        ]);
        $order->forceFill(['wallet_amount' => 200, 'points_redeemed' => 100])->save();
        $order->items()->create(['product_id' => $product->id, 'name' => $product->name, 'price' => 1000, 'quantity' => 1, 'subtotal' => 1000]);

        return $order;
    }

    private function balances(): array
    {
        return [app(WalletService::class)->balanceFor('01712345678'), (int) Customer::firstOrFail()->points];
    }

    public function test_an_order_moved_to_trash_returns_the_credit_and_points_it_used(): void
    {
        $order = $this->partPaidOrder();
        $this->actingAs($this->admin());

        // Out of the Trash and in again, twice: never more than was spent.
        foreach ([1, 2] as $round) {
            $this->delete(route('admin.orders.destroy', $order))->assertSessionHas('success');
            $this->assertSame([200.0, 100], $this->balances(), "round $round, deleted");

            $this->post(route('admin.orders.restore', $order->id))->assertSessionHas('success');
            $this->assertSame([0.0, 0], $this->balances(), "round $round, restored");
        }
        $this->assertSame(100, (int) $order->fresh()->points_redeemed);

        // A cancellation afterwards still gives both back, once.
        app(TransitionOrderStatus::class)->handle($order->fresh(), 'cancelled');
        $this->assertSame([200.0, 100], $this->balances());
    }

    public function test_an_order_whose_credit_was_spent_since_stays_in_the_trash(): void
    {
        $order = $this->partPaidOrder();
        $this->actingAs($this->admin());
        $this->post(route('admin.orders.bulk-delete'), ['ids' => [$order->id]])->assertSessionHas('success');
        app(WalletService::class)->adjust('01712345678', -150);

        $this->post(route('admin.orders.restore', $order->id))->assertSessionHas('error');

        $this->assertSoftDeleted($order);
        $this->assertSame([50.0, 100], $this->balances());
        $this->assertSame(6, (int) Product::firstOrFail()->stock_quantity);
    }

    public function test_deleting_a_shipped_order_gives_nothing_back(): void
    {
        $order = $this->partPaidOrder('shipped');
        $this->actingAs($this->admin())->delete(route('admin.orders.destroy', $order));

        $this->assertSame([0.0, 0], $this->balances());
    }

    // ── Accounts ─────────────────────────────────────────────────────────────

    private function googleSignIn(array $profile)
    {
        Setting::put('integrations', ['google_client_id' => 'id', 'google_client_secret' => 'secret', 'google_login_enabled' => true]);
        config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret']);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 't']),
            'www.googleapis.com/*' => Http::response($profile),
        ]);

        return $this->withSession(['google_oauth_state' => 's'])->get(route('customer.google.callback', ['state' => 's', 'code' => 'c']));
    }

    public function test_an_address_google_has_not_confirmed_opens_nobodys_account(): void
    {
        $owner = Customer::create(['name' => 'Rima', 'phone' => '01712345678', 'email' => 'rima@example.com']);

        $this->googleSignIn(['sub' => 'g-1', 'email' => 'rima@example.com', 'email_verified' => false])
            ->assertRedirect(route('customer.login'));

        $this->assertGuest('customer');
        $this->assertNull($owner->fresh()->google_id);
    }

    public function test_a_confirmed_address_still_signs_in(): void
    {
        $owner = Customer::create(['name' => 'Rima', 'phone' => '01712345678', 'email' => 'rima@example.com']);

        $this->googleSignIn(['sub' => 'g-1', 'email' => 'rima@example.com', 'email_verified' => true]);

        $this->assertAuthenticatedAs($owner, 'customer');
    }

    public function test_a_reset_code_works_however_the_number_is_typed(): void
    {
        $customer = Customer::create(['name' => 'Rima', 'phone' => '01712345678', 'password' => 'old-secret']);
        $text = '';
        $sms = Mockery::mock(SmsService::class)->makePartial();
        // A code is only offered while SMS is switched on (AccountSafety20261227Test).
        $sms->shouldReceive('isEnabled')->andReturn(true);
        $sms->shouldReceive('send')->once()->andReturnUsing(function ($to, $message) use (&$text) {
            $text = $message;

            return true;
        });
        $this->app->instance(SmsService::class, $sms);

        $this->post(route('customer.password.send'), ['phone' => '+880 1712-345678'])->assertSessionHasNoErrors();
        preg_match('/\b\d{6}\b/', $text, $m);

        $this->post(route('customer.password.update'), [
            'phone' => '01712345678', 'otp' => $m[0], 'password' => 'new-secret', 'password_confirmation' => 'new-secret',
        ])->assertRedirect(route('account'));
        $this->assertAuthenticatedAs($customer, 'customer');
    }

    public function test_registering_a_number_that_has_ordered_says_what_to_do(): void
    {
        Customer::create(['name' => 'Rima', 'phone' => '01712345678']);

        $this->post(route('customer.register.post'), [
            'name' => 'Rima', 'phone' => '01712345678', 'password' => 'secret12', 'password_confirmation' => 'secret12',
        ])->assertSessionHasErrors(['phone' => 'This number already has an account, from an earlier order or sign-up. Use "Forgot password" on the login page to set a password for it.']);
    }

    // ── Reviews, categories, purchase orders ─────────────────────────────────

    public function test_a_review_keeps_the_number_the_way_orders_do(): void
    {
        $product = $this->product();
        $this->post(route('review.store', $product), ['author_name' => 'Rima', 'phone' => '+880 1712-345678', 'rating' => 5]);
        $this->assertSame('01712345678', Review::firstOrFail()->phone);

        $this->assertNull($product->reviews()->create(['author_name' => 'A', 'rating' => 5, 'phone' => ''])->phone);
    }

    public function test_the_category_list_counts_every_category_in_one_query(): void
    {
        [$rings, $gifts, $empty] = array_map(fn ($n) => Category::create(['name' => $n, 'is_active' => true]), ['Rings', 'Gifts', 'Empty']);
        $a = $this->product(['category_id' => $rings->id]);
        $a->categories()->sync([$rings->id, $gifts->id]);       // both ways in Rings: counted once
        $b = $this->product(['slug' => 'b', 'category_id' => $rings->id]);
        $gone = $this->product(['slug' => 'c', 'category_id' => $gifts->id]);
        $gone->delete();

        $counts = Category::productCounts();
        $this->assertSame([2, 1, 0], [$counts[$rings->id], $counts[$gifts->id], $counts[$empty->id] ?? 0]);
    }

    public function test_a_purchase_order_keeps_its_lines_when_a_save_fails(): void
    {
        $line = fn (string $name) => ['product_name' => $name, 'qty' => 2, 'unit_cost' => 10, 'variants_json' => '[]', 'attribute_names_json' => '[]'];
        $this->actingAs($this->admin());
        $head = ['supplier_id' => Supplier::create(['name' => 'Yiwu Boxes'])->id, 'status' => array_key_first(PurchaseOrder::STATUSES), 'currency' => 'BDT', 'exchange_rate' => 1];
        $this->post(route('admin.purchase-orders.store'), $head + ['items' => [$line('Ring box')]])->assertSessionHasNoErrors();
        $po = PurchaseOrder::firstOrFail();

        PurchaseOrderItem::creating(fn ($i) => $i->product_name === 'Breaks' ? throw new \RuntimeException('disk full') : null);
        $this->put(route('admin.purchase-orders.update', $po), $head + ['items' => [$line('Pouch'), $line('Breaks')]])
            ->assertStatus(500);

        $this->assertSame(['Ring box'], $po->items()->pluck('product_name')->all());
    }

    // ── Admin on a phone ─────────────────────────────────────────────────────

    /** A table wider than the phone must scroll inside its card, not be cut off. */
    public function test_no_admin_table_sits_in_a_card_that_cuts_it_off(): void
    {
        $cut = collect(File::allFiles(resource_path('views/admin')))
            ->filter(fn ($f) => preg_match('/<div class="[^"]*\boverflow-hidden\b[^"]*"[^>]*>\s*<table/', $f->getContents()))
            ->map(fn ($f) => $f->getRelativePathname())->values()->all();

        $this->assertSame([], $cut, 'Use overflow-x-auto on the card around a table, or its last columns cannot be reached on a phone.');
    }
}
