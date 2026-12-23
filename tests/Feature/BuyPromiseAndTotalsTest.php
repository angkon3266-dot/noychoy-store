<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\Setting;
use App\Support\BuyPromise;
use App\Support\DeliveryZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Owner, 2026-12-24: delivery is in every total, "Cash on delivery · ৳80
 * delivery · 3-day returns" sits beside every buy button, and the stored copy
 * (returns, About, hero, homepage reviews) follows.
 */
class BuyPromiseAndTotalsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::put('free_shipping_threshold', 3000);
        $this->flat(80);
    }

    protected function flat(int $charge): void
    {
        Setting::put(DeliveryZone::SETTING, false);
        Setting::put(DeliveryZone::FLAT_SETTING, $charge);
    }

    protected function product(array $extra = []): Product
    {
        return Product::create($extra + [
            'name' => 'Ring', 'slug' => 'ring', 'status' => 'published',
            'price' => 500, 'manage_stock' => true, 'stock_quantity' => 9, 'in_stock' => true,
        ]);
    }

    public function test_bag_cart_and_order_all_come_to_the_same_total(): void
    {
        $added = $this->postJson('/cart/add/'.$this->product()->slug, ['qty' => 1])->assertOk();
        // Whatever the reward ladder takes off, delivery is on top of it.
        $total = round($added->json('subtotal') - $added->json('discount') + 80, 2);

        $added->assertJson(['delivery_text' => money(80), 'total' => $total, 'total_text' => money($total), 'outside_extra_text' => null]);
        $this->getJson('/cart/mini')->assertJson(['total' => $total]);
        $this->get('/cart')->assertInertia(fn (Assert $p) => $p->where('summary.total_text', money($total)));
        $this->get('/checkout')->assertInertia(fn (Assert $p) => $p
            ->where('summary', fn ($s) => round($s['sub'] + $s['shipInside'], 2) === $total));

        $this->post('/checkout', [
            'name' => 'Test Buyer', 'phone' => '01712345678', 'address' => '12 Road, Dhaka', 'is_inside_dhaka' => 1,
        ])->assertRedirect();
        $this->assertEquals($total, (float) Order::first()->total);
    }

    public function test_free_delivery_adds_nothing(): void
    {
        $r = $this->postJson('/cart/add/'.$this->product(['price' => 3200])->slug, ['qty' => 1])->assertOk();

        $this->assertTrue($r->json('free_shipping'));
        $this->assertEquals(round($r->json('subtotal') - $r->json('discount'), 2), $r->json('total'));
    }

    public function test_zones_that_differ_say_what_outside_adds(): void
    {
        Setting::put(DeliveryZone::SETTING, true);
        Setting::put('shipping_inside', 70);
        Setting::put('shipping_outside', 130);

        $this->postJson('/cart/add/'.$this->product()->slug, ['qty' => 1])
            ->assertJson(['delivery_text' => money(70), 'outside_extra_text' => money(60)]);
        $this->assertSame(money(70).'–'.money(130).' delivery', BuyPromise::toArray()['delivery']);
    }

    public function test_an_empty_bag_owes_no_delivery(): void
    {
        $this->getJson('/cart/mini')->assertJson(['total' => 0]);
    }

    public function test_every_page_carries_the_promise(): void
    {
        $this->get('/shop')->assertInertia(fn (Assert $p) => $p
            ->where('chrome.promise.cod', 'Cash on delivery')
            ->where('chrome.promise.delivery', money(80).' delivery')
            ->where('chrome.promise.returns', '3-day returns')
            ->where('chrome.promise.freeFrom', fn ($v) => (float) $v === 3000.0));
    }

    public function test_the_hero_names_the_lowest_price_in_stock(): void
    {
        Setting::put('theme', ['homepage_template' => 'signature']);
        $this->product(['name' => 'Gone', 'slug' => 'gone', 'price' => 100, 'stock_quantity' => 0, 'in_stock' => false]);
        $this->product();

        $this->get('/')->assertInertia(fn (Assert $p) => $p
            ->where('hero.fromText', money(500))
            ->where('hero.secondaryText', 'Best sellers')
            ->where('hero.secondaryLink', route('best-sellers')));
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_12_24_100000_store_copy_returns_story_hero_reviews.php');
    }

    public function test_the_migration_updates_shipped_copy_and_down_restores_it(): void
    {
        $about = '<p>Intro.</p>'."\r\n".'<p>Our stones are cubic zirconia: lab-made, cut the same way a diamond is, and brilliant in the light. They are not diamonds, and we will never imply otherwise. Plenty of shops in this category leave that comfortably vague. We would rather put the material on every product page and let the piece earn its place.</p><p>you have seven days to tell us and we will make it right.</p>'."\r\n".'<p>If you would rather talk to a person first, call or message us. Someone here will answer.</p>';
        $refund = "<h3>7 days to change your mind</h3>\r\n<p>If a piece isn't right, you have 7 days from delivery to return it for an exchange or a refund — no reason needed. Contact us with your order number and we will arrange the pickup or drop-off.</p><p>within 7 working days.</p>";
        Setting::put('pages', ['about' => ['body' => $about], 'refund' => ['body' => $refund]]);
        Setting::put('theme', ['pdp_returns_text' => '- 7 days to change your mind: unused']);
        Setting::put('home_content', ['hero_secondary_text' => 'Track order', 'hero_secondary_link' => 'https://x.test/track', 'reviews_ids' => []]);

        $this->migration()->up();

        $pages = Setting::get('pages');
        $this->assertStringContainsString('Cubic zirconia and moissanite are two different', $pages['about']['body']);
        $this->assertStringContainsString('three days from delivery', $pages['about']['body']);
        $this->assertStringNotContainsString('call or message', $pages['about']['body']);
        $this->assertStringContainsString('you have 3 days from delivery', $pages['refund']['body']);
        $this->assertStringContainsString('on or before 24 December 2026 keep the 7 days', $pages['refund']['body']);
        $this->assertStringContainsString('within 7 working days', $pages['refund']['body']);   // refund processing time, not the window
        $this->assertSame('- 3 days to change your mind: unused', Setting::get('theme')['pdp_returns_text']);
        $this->assertSame('Best sellers', Setting::get('home_content')['hero_secondary_text']);
        $this->assertSame([], Setting::get('home_content')['reviews_ids']);   // those reviews are not in this shop

        $this->migration()->down();
        $this->assertSame($about, Setting::get('pages')['about']['body']);
        $this->assertSame($refund, Setting::get('pages')['refund']['body']);
        $this->assertSame('Track order', Setting::get('home_content')['hero_secondary_text']);
    }

    public function test_the_migration_leaves_the_owners_own_words_alone(): void
    {
        Setting::put('pages', ['about' => ['body' => '<p>My own story.</p>']]);
        Setting::put('home_content', ['hero_secondary_text' => 'Visit us', 'reviews_ids' => [9]]);

        $this->migration()->up();

        $this->assertSame('<p>My own story.</p>', Setting::get('pages')['about']['body']);
        $this->assertSame('Visit us', Setting::get('home_content')['hero_secondary_text']);
        $this->assertSame([9], Setting::get('home_content')['reviews_ids']);
    }

    public function test_the_migration_picks_the_six_reviews_only_when_they_are_the_right_ones(): void
    {
        $p = $this->product();
        foreach ([524 => 'Safira', 7 => 'Sayada fatama', 3 => 'Munia', 6 => 'Shahedin', 5 => 'Areeba', 2 => 'Shayla Rahman'] as $id => $who) {
            Review::forceCreate(['id' => $id, 'product_id' => $p->id, 'author_name' => $who, 'rating' => 5, 'status' => 'approved', 'body' => 'Lovely piece']);
        }
        Setting::put('home_content', ['hero_eyebrow' => 'x']);

        $this->migration()->up();

        $this->assertSame([524, 7, 3, 6, 5, 2], Setting::get('home_content')['reviews_ids']);
    }
}
