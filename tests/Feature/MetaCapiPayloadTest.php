<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Services\Meta\MetaTrackingService;
use App\Support\MetaIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * What actually leaves the server for the Conversions API.
 *
 * Asserted against the intercepted HTTP request rather than the service's
 * return value, because Meta's match quality is decided entirely by the shape
 * of this payload — and a field that is missing, double-hashed or hashed when
 * it shouldn't be produces no error anywhere, just a lower score days later.
 */
class MetaCapiPayloadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // A shopper whose browser has run a page before (TrackVisit::confirmed).
        $this->asSeenBrowser();

        $this->configureMeta();

        Http::fake([
            'graph.facebook.com/*' => Http::response(['events_received' => 1, 'fbtrace_id' => 'trace-1'], 200),
        ]);
    }

    /** The user_data block of the single event in the last CAPI request. */
    protected function lastUserData(): array
    {
        $sent = null;
        Http::recorded(function ($request) use (&$sent) {
            $sent = $request;

            return true;
        });

        $this->assertNotNull($sent, 'no CAPI request was sent');

        return $sent->data()['data'][0]['user_data'] ?? [];
    }

    /** The last event sent, or the last one of that name: a page also sends its PageView. */
    protected function lastEvent(?string $name = null): array
    {
        $sent = null;
        Http::recorded(function ($request) use (&$sent, $name) {
            if ($name === null || ($request->data()['data'][0]['event_name'] ?? null) === $name) {
                $sent = $request;
            }

            return true;
        });

        return $sent?->data()['data'][0] ?? [];
    }

    protected function product(): Product
    {
        return Product::create([
            'name' => 'Gold Ring',
            'slug' => 'gold-ring',
            'status' => 'published',
            'price' => 550,
            'category_id' => Category::create(['name' => 'Rings', 'slug' => 'rings'])->id,
        ]);
    }

    // ── The anonymous case ───────────────────────────────────────────────────

    public function test_an_anonymous_visitor_from_an_ad_sends_ip_ua_and_fbc(): void
    {
        $product = $this->product();

        $this->withUnencryptedCookie(MetaIdentity::FBP_COOKIE, 'fb.1.1700000000000.99')
            ->get('/product/'.$product->slug.'?fbclid=IwAR0testclick')
            ->assertOk();

        $user = $this->lastUserData();

        $this->assertArrayHasKey('client_ip_address', $user);
        $this->assertArrayHasKey('client_user_agent', $user);
        $this->assertSame('fb.1.1700000000000.99', $user['fbp']);
        $this->assertStringEndsWith('.IwAR0testclick', $user['fbc']);

        // Anonymous, so no email/phone/name — that is expected and correct.
        $this->assertArrayNotHasKey('em', $user);
        $this->assertArrayNotHasKey('ph', $user);

        // …but the visitor is still identifiable to this store alone.
        $this->assertNotEmpty($user['external_id']);
    }

    public function test_a_direct_visitor_sends_no_fbc(): void
    {
        $product = $this->product();

        $this->get('/product/'.$product->slug)->assertOk();

        $this->assertArrayNotHasKey('fbc', $this->lastUserData());
    }

    public function test_the_four_unhashable_parameters_are_sent_in_the_clear(): void
    {
        $product = $this->product();

        $this->withUnencryptedCookie(MetaIdentity::FBP_COOKIE, 'fb.1.1700000000000.99')
            ->get('/product/'.$product->slug.'?fbclid=IwAR0testclick')->assertOk();

        $user = $this->lastUserData();

        foreach (['fbp', 'fbc', 'client_ip_address', 'client_user_agent'] as $key) {
            $this->assertFalse(
                MetaIdentity::isHashed((string) $user[$key]),
                "{$key} must not be hashed — Meta discards it if it is",
            );
        }
    }

    // ── The identified case ──────────────────────────────────────────────────

    public function test_a_purchase_sends_the_customer_fields_hashed(): void
    {
        $order = $this->order();

        app(MetaTrackingService::class)->purchase($order, $order->order_number);

        $user = $this->lastUserData();

        foreach (['em', 'ph', 'fn', 'ln', 'ct'] as $key) {
            $this->assertArrayHasKey($key, $user, "{$key} missing from Purchase");
            $this->assertTrue(MetaIdentity::isHashed($user[$key][0]), "{$key} was not hashed");
        }

        // The exact digests Meta will compare against.
        $this->assertSame([hash('sha256', 'buyer@example.com')], $user['em']);
        $this->assertSame([hash('sha256', '8801712345678')], $user['ph']);
        $this->assertSame([hash('sha256', 'fatima')], $user['fn']);
        $this->assertSame([hash('sha256', 'rahman')], $user['ln']);
    }

    public function test_a_purchase_reads_city_and_district_from_the_address(): void
    {
        $order = $this->order();
        $order->update(['city' => null, 'district' => null, 'shipping_address' => 'House 4, GEC Circle, Chittagong']);
        app(MetaTrackingService::class)->purchase($order, 'P.1');

        $both = [hash('sha256', 'chattogram'), hash('sha256', 'chittagong')];
        $this->assertSame($both, $this->lastUserData()['ct']);
        $this->assertSame($both, $this->lastUserData()['st']);
    }

    public function test_a_purchase_with_no_readable_place_sends_neither(): void
    {
        $order = $this->order();
        // Inside Dhaka by the switch, which is on for every order.
        $order->update(['city' => null, 'district' => null, 'is_inside_dhaka' => true, 'shipping_address' => 'House 4, Road 2, Block C']);
        app(MetaTrackingService::class)->purchase($order, 'P.2');

        $this->assertArrayNotHasKey('ct', $this->lastUserData());
        $this->assertArrayNotHasKey('st', $this->lastUserData());
        $this->assertArrayHasKey('ph', $this->lastUserData());
    }

    public function test_a_full_name_is_never_sent_as_the_first_name(): void
    {
        // "fatima rahman" hashed into fn matches nobody in Meta's graph.
        app(MetaTrackingService::class)->purchase($this->order(), '10001');

        $this->assertNotSame(
            [hash('sha256', 'fatimarahman')],
            $this->lastUserData()['fn'],
        );
    }

    // ── Country ──────────────────────────────────────────────────────────────

    public function test_no_country_is_sent_until_the_merchant_picks_one(): void
    {
        // Guessing it from the currency or the phone format would produce a
        // hash that matches nobody — worse than omitting the field.
        app(MetaTrackingService::class)->purchase($this->order(), '10001');

        $this->assertArrayNotHasKey('country', $this->lastUserData());
    }

    public function test_the_chosen_country_is_hashed_into_the_payload(): void
    {
        $this->configureMeta(['country' => 'bd']);

        app(MetaTrackingService::class)->purchase($this->order(), '10001');

        $this->assertSame([hash('sha256', 'bd')], $this->lastUserData()['country']);
    }

    public function test_the_admin_can_choose_a_country_and_clear_it_again(): void
    {
        $admin = \App\Models\User::create([
            'name' => 'Admin', 'email' => 'a@b.test', 'password' => bcrypt('x'), 'role' => 'admin',
        ]);

        $save = fn (array $extra) => $this->actingAs($admin)
            ->post(route('admin.meta.tracking.save'), $extra + ['pixel_id' => '1234567890']);

        $save(['country' => 'gb']);
        $this->assertSame('gb', app(\App\Services\Meta\MetaSettings::class)->get('country'));

        $save(['country' => '']);
        $this->assertNull(app(\App\Services\Meta\MetaSettings::class)->get('country'));
    }

    public function test_the_settings_page_offers_the_country_picker(): void
    {
        $this->configureMeta(['country' => 'gb']);

        $admin = \App\Models\User::create([
            'name' => 'Admin', 'email' => 'a@b.test', 'password' => bcrypt('x'), 'role' => 'admin',
        ]);

        $html = $this->actingAs($admin)
            ->get(route('admin.meta.tracking'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('name="country"', $html);
        $this->assertStringContainsString('<option value="gb" selected>United Kingdom</option>', $html);
        $this->assertStringContainsString('Don’t send', $html);
        $this->assertStringContainsString('value="bd"', $html);
    }

    public function test_a_made_up_country_code_is_rejected(): void
    {
        $admin = \App\Models\User::create([
            'name' => 'Admin', 'email' => 'a@b.test', 'password' => bcrypt('x'), 'role' => 'admin',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.meta.tracking.save'), ['pixel_id' => '1234567890', 'country' => 'zz'])
            ->assertSessionHasErrors('country');
    }

    // ── Event shape ──────────────────────────────────────────────────────────

    public function test_website_events_declare_their_source(): void
    {
        $product = $this->product();
        $this->get('/product/'.$product->slug)->assertOk();

        $event = $this->lastEvent('ViewContent');

        $this->assertSame('website', $event['action_source']);
        $this->assertStringContainsString('/product/'.$product->slug, $event['event_source_url']);
        $this->assertSame('ViewContent', $event['event_name']);
    }

    public function test_the_browser_and_the_server_agree_on_the_view_content_event_id(): void
    {
        $product = $this->product();

        $html = $this->get('/product/'.$product->slug)->assertOk()->getContent();

        $serverEventId = $this->lastEvent()['event_id'];

        // The page hands the same id to the browser (the React product page
        // fires fbq ViewContent with it as eventID); if these ever drift apart
        // Meta counts one action twice.
        $this->assertStringContainsString($serverEventId, $html);
        $this->assertStringContainsString('vcEventId', $html);
    }

    /**
     * The feed lists a piece with sizes as its variants only, so the page's
     * own "prod-{id}" is their item_group_id and must be sent as a group.
     */
    public function test_a_view_names_the_catalogue_entry_the_feed_has(): void
    {
        $simple = $this->product();
        $sized = Product::create(['name' => 'Bangle', 'slug' => 'bangle', 'status' => 'published',
            'price' => 550, 'stock_quantity' => 5, 'in_stock' => true, 'has_variants' => true]);
        // Switched off in the shop, still a row in the feed.
        $off = ProductVariant::create(['product_id' => $sized->id, 'attributes' => ['Size' => '2.4'], 'stock_quantity' => 2, 'is_active' => false]);
        // Ticked as having options but with none made: an ordinary row.
        $empty = Product::create(['name' => 'Chain', 'slug' => 'chain', 'status' => 'published',
            'price' => 700, 'stock_quantity' => 5, 'in_stock' => true, 'has_variants' => true]);

        foreach ([$simple, $sized, $empty] as $p) {
            ProductImage::create(['product_id' => $p->id, 'path' => 'products/x.jpg', 'is_primary' => true]);
        }

        $lines = array_map('str_getcsv', explode("\n", trim($this->get('/feed/meta.csv')->streamedContent())));
        $feed = ['product' => array_column(array_slice($lines, 1), 0), 'product_group' => array_column(array_slice($lines, 1), 1)];

        foreach ([[$simple, 'product'], [$sized, 'product_group'], [$empty, 'product']] as [$p, $type]) {
            $page = $this->get('/product/'.$p->slug)->assertOk();
            $sent = $this->lastEvent('ViewContent')['custom_data'];

            $this->assertSame($type, $sent['content_type'], $p->name);
            $this->assertSame(['prod-'.$p->id], $sent['content_ids']);
            $this->assertContains($sent['content_ids'][0], $feed[$type]);

            // The Pixel's copy says the same.
            $page->assertInertia(fn ($i) => $i
                ->where('product.meta_content_id', 'prod-'.$p->id)
                ->where('product.meta_content_type', $type));
        }

        // A size put in the bag is a piece of its own.
        $off->update(['is_active' => true]);
        $this->post('/cart/add/bangle', ['variant_id' => $off->id, 'qty' => 1, 'event_id' => 'AddToCart.1']);
        $sent = $this->lastEvent('AddToCart')['custom_data'];
        $this->assertSame('product', $sent['content_type']);
        $this->assertSame(["prod-{$sized->id}-var-{$off->id}"], $sent['content_ids']);
    }

    public function test_the_purchase_event_id_is_the_order_number(): void
    {
        // Deterministic on purpose: a retry re-sends the same logical event
        // rather than inventing a second Purchase for one order.
        $order = $this->order();

        app(MetaTrackingService::class)->purchase($order, $order->order_number);

        $this->assertSame($order->order_number, $this->lastEvent()['event_id']);
    }

    // ── Test event code ──────────────────────────────────────────────────────

    public function test_a_leftover_test_code_does_not_divert_live_traffic(): void
    {
        $this->configureMeta(['test_event_code' => 'TEST1234']);
        app()->detectEnvironment(fn () => 'production');

        app(MetaTrackingService::class)->purchase($this->order(), '10001');

        $sent = null;
        Http::recorded(function ($request) use (&$sent) {
            $sent = $request;

            return true;
        });

        $this->assertArrayNotHasKey('test_event_code', $sent->data());
    }

    public function test_the_admin_test_panel_still_uses_the_code(): void
    {
        $this->configureMeta(['test_event_code' => 'TEST1234']);
        app()->detectEnvironment(fn () => 'production');

        app(MetaTrackingService::class)->sendTest('ViewContent');

        $sent = null;
        Http::recorded(function ($request) use (&$sent) {
            $sent = $request;

            return true;
        });

        $this->assertSame('TEST1234', $sent->data()['test_event_code']);
    }

    /**
     * Without a code the sample would be a real purchase. Events Manager
     * flagged exactly that ("all Purchase events send the same price"), so
     * the panel now refuses rather than sends.
     */
    public function test_the_admin_test_panel_refuses_without_a_code(): void
    {
        $this->configureMeta(['test_event_code' => '']);

        $result = app(MetaTrackingService::class)->sendTest('Purchase');

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('Test Event Code', $result['error']);
        Http::assertNothingSent();
    }

    public function test_a_value_that_is_not_above_zero_is_left_out(): void
    {
        $this->configureMeta();

        app(MetaTrackingService::class)->initiateCheckout(['prod-1'], 0.0, 1, 'IC.1');

        $sent = null;
        Http::recorded(function ($request) use (&$sent) {
            $sent = $request;

            return true;
        });

        $custom = $sent->data()['data'][0]['custom_data'];
        $this->assertArrayNotHasKey('value', $custom);
        $this->assertSame(['prod-1'], $custom['content_ids']);
    }

    protected function order(): Order
    {
        $order = Order::create([
            'order_number' => '10001',
            'customer_name' => 'Fatima Rahman',
            'customer_phone' => '01712345678',
            'customer_email' => 'Buyer@Example.com',
            'shipping_address' => '12 Road 5',
            'city' => 'Dhaka',
            'district' => 'Dhaka',
            'subtotal' => 550,
            'total' => 550,
            'status' => 'pending',
        ]);

        $order->items()->create([
            'product_id' => $this->product()->id,
            'name' => 'Gold Ring',
            'price' => 550,
            'quantity' => 1,
            'subtotal' => 550,
        ]);

        return $order->fresh('items');
    }

    /** Credentials live encrypted in the settings table, never in .env. */
    protected function configureMeta(array $extra = []): void
    {
        Setting::put('meta_integration', array_merge([
            'enabled' => true,
            'pixel_id' => '1234567890',
            'pixel_enabled' => true,
            'capi_enabled' => true,
            'capi_token_encrypted' => \Illuminate\Support\Facades\Crypt::encryptString('test-token'),
            // The admin Meta area sits behind a second password wall; the save
            // tests below need it to exist before the gate will let them past.
            'security_password' => bcrypt('meta-secret'),
        ], $extra));

        // MetaSettings memoises on first read; drop any instance built earlier.
        app()->forgetInstance(\App\Services\Meta\MetaSettings::class);
    }
}
