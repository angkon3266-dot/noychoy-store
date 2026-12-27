<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\PurchaseOrder;
use App\Models\PushSubscription;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ImageOptimizer;
use App\Services\WalletService;
use App\Support\SafeRemoteFetch;
use App\Support\ThrottledLog;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Admin hardening from the 27 Dec 2026 site review:
 *
 *  1. a purchase order number another PO already has is a message, not a 500;
 *  2. a customer CSV row with a cell too many no longer stops the import;
 *  3. a form that fails validation always says why;
 *  4. a few routes are kept for an administrator, and every role can put its
 *     own device on new-order alerts;
 *  5. real failures reach production's log (errors only), once an hour;
 *  6. smaller guards: remote image fetch, CSV formulas, failed-job pruning,
 *     a deprecation on the new-product form.
 */
class AdminHardening20261227Test extends TestCase
{
    use RefreshDatabase;

    protected function user(string $role): User
    {
        return User::firstOrCreate(
            ['email' => $role.'@test.local'],
            ['name' => ucfirst($role), 'password' => bcrypt('x'), 'role' => $role],
        );
    }

    protected function po(string $number): PurchaseOrder
    {
        $supplier = Supplier::firstOrCreate(['name' => 'Yiwu Jewels']);

        return PurchaseOrder::create(['supplier_id' => $supplier->id, 'status' => 'pending', 'currency' => 'USD', 'po_number' => $number]);
    }

    protected function poPayload(PurchaseOrder $po, array $extra = []): array
    {
        return array_merge(['supplier_id' => $po->supplier_id, 'status' => 'pending', 'currency' => 'USD'], $extra);
    }

    protected function order(string $number = 'NC-9001'): Order
    {
        return Order::create([
            'order_number' => $number, 'customer_name' => 'Rima', 'customer_phone' => '01712345678',
            'shipping_address' => 'X', 'subtotal' => 1000, 'shipping_cost' => 0, 'discount' => 0,
            'total' => 1000, 'payment_method' => 'cod', 'payment_status' => 'unpaid',
            'status' => 'pending', 'source' => 'web',
        ]);
    }

    // ── 1. Purchase order numbers ────────────────────────────────────────────

    public function test_a_po_cannot_take_another_pos_number(): void
    {
        $a = $this->po('PO-202612-AAAA');
        $b = $this->po('PO-202612-BBBB');

        // The autosave (JSON): the message the form prints beside "Not saved".
        $this->actingAs($this->user('admin'))
            ->putJson(route('admin.purchase-orders.update', $b), $this->poPayload($b, ['po_number' => $a->po_number]))
            ->assertStatus(422)
            ->assertJsonPath('errors.po_number.0', 'Another purchase order already uses this number.');

        // The Save button (a normal submit): back to the form with the message.
        $this->actingAs($this->user('admin'))
            ->from(route('admin.purchase-orders.edit', $b))
            ->put(route('admin.purchase-orders.update', $b), $this->poPayload($b, ['po_number' => $a->po_number]))
            ->assertRedirect(route('admin.purchase-orders.edit', $b))
            ->assertSessionHasErrors(['po_number' => 'Another purchase order already uses this number.']);

        $this->assertSame('PO-202612-BBBB', $b->fresh()->po_number);
    }

    public function test_a_po_keeps_its_own_number_when_saved_again(): void
    {
        $this->po('PO-202612-AAAA');
        $b = $this->po('PO-202612-BBBB');

        $this->actingAs($this->user('admin'))
            ->putJson(route('admin.purchase-orders.update', $b), $this->poPayload($b, ['po_number' => 'PO-202612-BBBB', 'notes' => 'Second look']))
            ->assertOk()
            ->assertJson(['ok' => true, 'po_number' => 'PO-202612-BBBB']);

        $this->assertSame('Second look', $b->fresh()->notes);
    }

    public function test_a_new_po_cannot_be_created_with_a_number_in_use(): void
    {
        $a = $this->po('PO-202612-AAAA');

        $this->actingAs($this->user('admin'))
            ->postJson(route('admin.purchase-orders.store'), $this->poPayload($a, ['po_number' => 'PO-202612-AAAA']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('po_number');

        $this->assertSame(1, PurchaseOrder::count());

        // Left blank, a number is made up as before.
        $this->actingAs($this->user('admin'))
            ->postJson(route('admin.purchase-orders.store'), $this->poPayload($a))
            ->assertOk();
        $this->assertSame(2, PurchaseOrder::count());
    }

    public function test_the_po_form_does_not_post_twice_or_suggest_old_numbers(): void
    {
        $html = $this->actingAs($this->user('admin'))
            ->get(route('admin.purchase-orders.create'))->assertOk()->getContent();

        // Leaving the page after Save must not fire the background save too:
        // on a new PO with a typed number those two creates collided.
        $this->assertMatchesRegularExpression('/onSubmit\(e\) \{.*?this\.dirty = false;\s*\},/s', $html);
        $this->assertMatchesRegularExpression('/name="po_number"[^>]*autocomplete="off"/', $html);
    }

    // ── 2. Customer import ───────────────────────────────────────────────────

    protected function importCsv(string $contents, string $name = 'customers.csv', string $mime = 'text/csv')
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, $contents);

        return $this->actingAs($this->user('admin'))
            ->from(route('admin.customers.import'))
            ->post(route('admin.customers.import.store'), [
                'file' => new UploadedFile($path, $name, $mime, null, true),
            ]);
    }

    public function test_a_row_with_an_extra_cell_does_not_stop_the_customer_import(): void
    {
        $res = $this->importCsv("name,phone,email,notes\n"
            ."Rima,01711195772,,VIP\n"
            ."Sadia,01811195772,,House 4, Road 7\n"      // an unquoted comma: five cells
            ."Nadia,01911195772,,,\n"                     // a trailing comma: five cells
            ."Mitu,01611195772,,Calls only\n");

        $res->assertRedirect(route('admin.customers.index'))
            ->assertSessionHas('success', 'Imported 4 new customer(s), updated 0.');

        $this->assertSame(4, Customer::count());
        $this->assertDatabaseHas('customers', ['name' => 'Sadia', 'phone' => '01811195772', 'notes' => 'House 4']);
        $this->assertDatabaseHas('customers', ['name' => 'Mitu', 'phone' => '01611195772']);
    }

    public function test_the_import_page_says_why_a_file_was_refused(): void
    {
        $this->importCsv('%PDF-1.4 not a spreadsheet', 'customers.pdf', 'application/pdf')
            ->assertRedirect(route('admin.customers.import'))
            ->assertSessionHasErrors('file');

        // The page the browser lands back on.
        $this->followingRedirects()
            ->importCsv('%PDF-1.4 not a spreadsheet', 'customers.pdf', 'application/pdf')
            ->assertOk()
            ->assertSee('Import customers')
            ->assertSee('Not saved')
            ->assertSee('The file field must be a file of type: csv, txt.');

        $this->assertSame(0, Customer::count());
    }

    // ── 3. Validation errors are never silent ────────────────────────────────

    public function test_a_page_without_its_own_error_box_still_shows_why_a_save_failed(): void
    {
        $po = $this->po('PO-202612-AAAA');
        $show = route('admin.purchase-orders.show', $po);

        // The PO page has no `flash` section and prints no errors of its own.
        $this->assertStringNotContainsString("@section('flash')", file_get_contents(resource_path('views/admin/purchase-orders/show.blade.php')));

        $this->actingAs($this->user('admin'))
            ->followingRedirects()
            ->from($show)
            ->post(route('admin.purchase-orders.status', $po), ['status' => 'teleported'])
            ->assertOk()
            ->assertSee('Not saved')
            ->assertSee('The selected status is invalid.');
    }

    public function test_an_error_a_page_already_shows_is_not_said_twice(): void
    {
        $a = $this->po('PO-202612-AAAA');
        $b = $this->po('PO-202612-BBBB');
        $message = 'Another purchase order already uses this number.';

        // The PO form prints its first error inside the page; the layout must
        // not repeat it above.
        $html = $this->actingAs($this->user('admin'))
            ->followingRedirects()
            ->from(route('admin.purchase-orders.edit', $b))
            ->put(route('admin.purchase-orders.update', $b), $this->poPayload($b, ['po_number' => $a->po_number]))
            ->assertOk()
            ->getContent();

        $this->assertSame(1, substr_count($html, $message));

        // A page with its own `flash` section words its errors itself, once.
        $html = $this->actingAs($this->user('admin'))
            ->followingRedirects()
            ->from(route('admin.customers.import'))
            ->post(route('admin.customers.import.store'), [])
            ->assertOk()
            ->getContent();

        $this->assertSame(1, substr_count($html, 'The file field is required.'));
    }

    // ── 4. Role reach ────────────────────────────────────────────────────────

    public function test_staff_cannot_delete_orders_for_good_or_touch_wallets(): void
    {
        $order = $this->order();
        $order->delete();
        $staff = $this->user('staff');

        $this->actingAs($staff)->delete(route('admin.orders.force-delete', $order))->assertForbidden();
        $this->assertNotNull(Order::withTrashed()->find($order->id));

        $this->actingAs($staff)->post(route('admin.orders.bulk-delete'), ['ids' => [$order->id]])->assertForbidden();
        $this->actingAs($staff)->post(route('admin.orders.merge'), [])->assertForbidden();
        $this->actingAs($staff)->post(route('admin.orders.card-templates.save'), ['quotes' => ['Hello']])->assertForbidden();

        $this->actingAs($staff)->post(route('admin.customers.wallets.store'), ['phone' => '01712345678', 'direction' => 'add', 'amount' => 500])->assertForbidden();
        $this->assertEquals(0, app(WalletService::class)->balanceFor('01712345678'));

        // Their ordinary work is untouched.
        $this->actingAs($staff)->get(route('admin.orders.index'))->assertOk();
    }

    public function test_a_manager_cannot_export_customers_or_add_wallet_credit(): void
    {
        $manager = $this->user('manager');
        $customer = Customer::create(['name' => 'Rima', 'phone' => '01712345678']);

        $this->actingAs($manager)->get(route('admin.customers.export'))->assertForbidden();
        $this->actingAs($manager)->get(route('admin.customers.import'))->assertForbidden();
        $this->actingAs($manager)->post(route('admin.customers.import.store'), [])->assertForbidden();

        $this->actingAs($manager)->post(route('admin.customers.wallets.store'), ['phone' => '01712345678', 'direction' => 'add', 'amount' => 500])->assertForbidden();
        $this->actingAs($manager)->post(route('admin.customers.wallets.bulk'), [])->assertForbidden();
        $this->actingAs($manager)->post(route('admin.customers.wallets.cashback'), [])->assertForbidden();
        $this->actingAs($manager)->post(route('admin.customers.wallets.template'), [])->assertForbidden();
        $this->assertEquals(0, app(WalletService::class)->balanceFor('01712345678'));

        $this->actingAs($manager)->post(route('admin.customers.points', $customer), ['points' => 500])->assertForbidden();
        $this->assertSame(0, (int) $customer->fresh()->points);

        // Managers keep the customer list and may look at the wallets.
        $this->actingAs($manager)->get(route('admin.customers.index'))->assertOk();
        $this->actingAs($manager)->get(route('admin.customers.wallets'))->assertOk();
    }

    public function test_an_administrator_still_reaches_all_of_it(): void
    {
        $admin = $this->user('admin');
        $order = $this->order();
        $order->delete();

        $this->actingAs($admin)->get(route('admin.customers.export'))->assertOk();
        $this->actingAs($admin)->get(route('admin.customers.import'))->assertOk();

        $this->actingAs($admin)->post(route('admin.customers.wallets.store'), ['phone' => '01712345678', 'direction' => 'add', 'amount' => 500])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertEquals(500, app(WalletService::class)->balanceFor('01712345678'));

        $this->actingAs($admin)->delete(route('admin.orders.force-delete', $order))->assertRedirect();
        $this->assertNull(Order::withTrashed()->find($order->id));

        $this->actingAs($admin)->post(route('admin.push.toggle'), ['on' => 0])->assertRedirect();
        $this->assertFalse((bool) Setting::get('admin_order_alerts'));
    }

    public function test_every_role_can_put_its_own_device_on_order_alerts(): void
    {
        $device = fn (string $id) => [
            'endpoint' => 'https://push.example.test/send/'.$id,
            'keys' => ['p256dh' => 'key-'.$id, 'auth' => 'auth-'.$id],
        ];

        foreach (['staff', 'manager'] as $role) {
            $user = $this->user($role);

            $this->actingAs($user)->postJson(route('admin.push.subscribe'), $device($role))->assertOk();
            $this->assertSame(1, PushSubscription::admins()->where('user_id', $user->id)->count());

            $this->assertNotSame(403, $this->actingAs($user)->post(route('admin.push.test'))->getStatusCode());

            $this->actingAs($user)->postJson(route('admin.push.unsubscribe'), ['endpoint' => $device($role)['endpoint']])->assertOk();
            $this->assertSame(0, PushSubscription::admins()->where('user_id', $user->id)->count());

            // The switch for every device at once stays with the administrator.
            Setting::put('admin_order_alerts', true);
            $this->actingAs($user)->post(route('admin.push.toggle'), ['on' => 0])->assertForbidden();
            $this->assertTrue((bool) Setting::get('admin_order_alerts'));
        }
    }

    public function test_every_administrator_only_route_exists(): void
    {
        // A renamed route would quietly fall off the list.
        foreach (array_merge(User::ADMIN_ONLY_ROUTES, User::EVERY_ROLE_ROUTES) as $name) {
            $this->assertTrue(Route::has($name), "No route is named {$name}.");
        }

        $staff = new User(['role' => 'staff']);
        $this->assertFalse($staff->canUseRoute('admin.orders.force-delete'));
        $this->assertTrue($staff->canUseRoute('admin.orders.destroy'));
        $this->assertTrue($staff->canUseRoute('admin.push.subscribe'));
        $this->assertFalse($staff->canUseRoute('admin.push.toggle'));
        $this->assertFalse($staff->canUseRoute('admin.customers.index'));
        $this->assertTrue((new User(['role' => 'admin']))->canUseRoute('admin.orders.force-delete'));
    }

    // ── 5. Failures reach the log, once an hour ──────────────────────────────

    public function test_a_rejected_courier_webhook_is_an_error_logged_once_an_hour(): void
    {
        Setting::put('integrations', ['steadfast_webhook_secret' => 'the-real-secret']);
        Log::spy();

        $this->postJson('/webhooks/steadfast?token=a-wrong-guess', ['consignment_id' => '1'])->assertStatus(401);
        $this->postJson('/webhooks/steadfast?token=another-guess', ['consignment_id' => '1'])->assertStatus(401);

        Log::shouldHaveReceived('error')->once()->withArgs(function ($message, $context) {
            $line = json_encode($context);

            return $message === 'Steadfast webhook rejected'
                && $context['reason'] === 'token mismatch'
                && ! str_contains($line, 'the-real-secret')
                && ! str_contains($line, 'a-wrong-guess');
        });

        // An hour on, it is said again.
        $this->travel(61)->minutes();
        $this->postJson('/webhooks/steadfast?token=a-wrong-guess', ['consignment_id' => '1'])->assertStatus(401);
        Log::shouldHaveReceived('error')->twice();
    }

    public function test_a_throttled_error_keeps_kinds_apart(): void
    {
        Log::spy();

        ThrottledLog::error('test.kind_one', 'First kind');
        ThrottledLog::error('test.kind_one', 'First kind');
        ThrottledLog::error('test.kind_two', 'Second kind');

        Log::shouldHaveReceived('error')->twice();
    }

    // ── 6. Smaller guards ────────────────────────────────────────────────────

    public function test_a_supplier_link_that_points_inside_the_server_is_never_opened(): void
    {
        Http::fake(['*' => Http::response('<meta property="og:image" content="https://example.com/a.jpg">', 200)]);

        foreach (['http://127.0.0.1/admin', 'http://169.254.169.254/latest/meta-data', 'http://localhost:6379/'] as $url) {
            $this->actingAs($this->user('admin'))->postJson(route('admin.purchase-orders.fetch-image'), ['url' => $url])
                ->assertOk()->assertJson(['ok' => false]);
        }

        Http::assertNothingSent();
    }

    public function test_an_image_url_that_is_not_a_public_web_address_is_never_fetched(): void
    {
        Storage::fake('public');
        Http::fake(['*' => Http::response('should never be asked for', 200)]);

        $secret = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($secret, 'APP_KEY=base64:not-for-the-media-library');

        $refused = [
            'file://'.str_replace('\\', '/', $secret),
            $secret,
            'http://127.0.0.1/admin/logo.png',
            'http://localhost/logo.png',
            'https://[::1]/logo.png',
            'http://10.0.0.8/logo.png',
            'http://192.168.1.1:8080/logo.png',
            'http://169.254.169.254/latest/meta-data/',
            'http://[fe80::1]/logo.png',
            'http://[::ffff:127.0.0.1]/logo.png',
            'ftp://203.0.113.9/logo.png',
            'gopher://127.0.0.1:6379/_FLUSHALL',
        ];

        foreach ($refused as $url) {
            // Refused the way a failed download always was: the address back.
            $this->assertSame($url, app(ImageOptimizer::class)->storeWebpFromUrl($url, 'products'), $url);
        }

        Http::assertNothingSent();
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_a_public_image_address_is_still_downloaded(): void
    {
        Storage::fake('public');

        $img = imagecreatetruecolor(40, 40);
        ob_start();
        imagewebp($img, null, 80);
        $binary = ob_get_clean();

        Http::fake([
            // A public page may answer with a redirect to a private address.
            '8.8.4.4/*' => Http::response('', 302, ['Location' => 'http://127.0.0.1/internal.png']),
            '8.8.8.8/moved.webp' => Http::response('', 302, ['Location' => '/real.webp']),
            '8.8.8.8/*' => Http::response($binary, 200, ['Content-Type' => 'image/webp']),
        ]);

        $path = app(ImageOptimizer::class)->storeWebpFromUrl('https://8.8.8.8/moved.webp', 'products');
        $this->assertStringStartsWith('products/', $path);
        Storage::disk('public')->assertExists($path);

        $this->assertSame('http://8.8.4.4/a.png', app(ImageOptimizer::class)->storeWebpFromUrl('http://8.8.4.4/a.png', 'products'));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '127.0.0.1'));
    }

    public function test_only_public_addresses_count_as_public(): void
    {
        foreach (['8.8.8.8', '203.0.114.9', '2001:4860:4860::8888'] as $ip) {
            $this->assertTrue(SafeRemoteFetch::isPublicIp($ip), $ip);
        }

        foreach ([
            '127.0.0.1', '0.0.0.0', '10.1.2.3', '172.16.0.1', '192.168.0.10', '169.254.169.254', '100.64.0.1',
            '224.0.0.1', '255.255.255.255', '::1', '::', 'fe80::1', 'fc00::1', 'fd12:3456::1', '::ffff:127.0.0.1',
            '::ffff:8.8.8.8', '64:ff9b::7f00:1', 'ff02::1', 'not-an-ip',
        ] as $ip) {
            $this->assertFalse(SafeRemoteFetch::isPublicIp($ip), $ip);
        }
    }

    public function test_the_customer_export_disarms_formulas_behind_leading_whitespace(): void
    {
        Customer::create(['name' => "\t=HYPERLINK(\"http://evil.test\",\"Click\")", 'phone' => '01712345678']);
        Customer::create(['name' => "  \r\n+1+1", 'phone' => '01812345678']);
        Customer::create(['name' => '@SUM(A1)', 'phone' => '01912345678']);
        Customer::create(['name' => 'Rima - Dhaka', 'phone' => '01612345678']);

        $csv = $this->actingAs($this->user('admin'))->get(route('admin.customers.export'))->assertOk()->streamedContent();
        // Read it back the way a spreadsheet would, keyed by phone.
        $rows = [];
        $handle = fopen('php://memory', 'r+');
        fwrite($handle, substr($csv, 3)); // past the BOM
        rewind($handle);
        while (($line = fgetcsv($handle)) !== false) {
            $rows[$line[1] ?? ''] = $line[0];
        }
        fclose($handle);

        $this->assertSame("'\t=HYPERLINK(\"http://evil.test\",\"Click\")", $rows['01712345678']);
        $this->assertSame("'  \r\n+1+1", $rows['01812345678']);
        $this->assertSame("'@SUM(A1)", $rows['01912345678']);
        $this->assertSame('Rima - Dhaka', $rows['01612345678']); // an ordinary name is left as typed
    }

    public function test_failed_jobs_are_pruned_daily_after_thirty_days(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'queue:prune-failed'));

        $this->assertNotNull($event, 'queue:prune-failed is not scheduled.');
        $this->assertStringContainsString('--hours=720', $event->command);
        $this->assertSame('25 4 * * *', $event->expression);
        $this->assertSame('queue-prune-failed', $event->description);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_the_new_product_form_raises_no_deprecation(): void
    {
        $deprecations = [];
        set_error_handler(function (int $level, string $message) use (&$deprecations) {
            if ($level === E_DEPRECATED) {
                $deprecations[] = $message;
            }

            return true;
        });

        try {
            $this->actingAs($this->user('admin'))->get(route('admin.products.create'))->assertOk();
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], array_values(array_filter($deprecations, fn ($m) => str_contains($m, 'addslashes'))));
    }
}
