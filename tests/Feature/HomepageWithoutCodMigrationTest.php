<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Owner, 27 Dec 2026: no "cash on delivery" writing on the homepage. The
 * stored chip, gift tile, footer sentence, footer badge and meta description
 * sentence go; everything else the owner wrote stays, and it can be undone.
 */
class HomepageWithoutCodMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const FILE = '2026_12_27_230000_homepage_without_cash_on_delivery.php';

    private function migration()
    {
        return require database_path('migrations/'.self::FILE);
    }

    /** The "Our promise" badges as the homepage gets them. */
    private function badges(): array
    {
        $data = \App\Support\Storefront\HomePageData::make(collect(), collect(), collect(), collect(), collect());

        return collect($data['promise']['badges'])->all();
    }

    private function store(): void
    {
        Setting::put('home_content', [
            'hero_heading' => 'Our own heading',
            'hero_trust' => ['Cash on delivery', 'Delivered by Steadfast'],
            'gift_promises' => [
                ['icon' => 'gift', 'title' => 'Gift-ready packing', 'text' => 'No price slip in the box'],
                ['icon' => 'cash', 'title' => 'Cash on delivery', 'text' => 'Pay when it arrives'],
            ],
            'seo_description' => 'Earrings and rings from NoyChoy.com, Dhaka. Cash on delivery all over Bangladesh.',
        ]);
        Setting::put('theme', [
            'footer_about' => 'Handpicked jewelry, delivered across Bangladesh. Cash on delivery available.',
            'trust_cod' => 'Cash on delivery',
            'trust_badges' => [
                ['icon' => 'cash', 'title' => 'Cash on Delivery', 'text' => 'Pay when your order arrives'],
                ['icon' => 'truck', 'title' => 'Fast delivery', 'text' => ''],
            ],
        ]);
    }

    public function test_the_stored_cash_on_delivery_words_go_and_the_rest_stays(): void
    {
        $this->store();

        $this->migration()->up();
        Setting::flushMemo();

        $home = Setting::get('home_content');
        $this->assertSame('Our own heading', $home['hero_heading']);
        $this->assertSame(['Delivered by Steadfast'], $home['hero_trust']);
        $this->assertSame([['icon' => 'gift', 'title' => 'Gift-ready packing', 'text' => 'No price slip in the box']], $home['gift_promises']);
        $this->assertSame('Earrings and rings from NoyChoy.com, Dhaka.', $home['seo_description']);

        $theme = Setting::get('theme');
        $this->assertSame('Handpicked jewelry, delivered across Bangladesh.', $theme['footer_about']);
        $this->assertSame([['icon' => 'truck', 'title' => 'Fast delivery', 'text' => '']], $theme['trust_badges']);
        // The cart's promise line is not the homepage's.
        $this->assertSame('Cash on delivery', $theme['trust_cod']);

        // An emptied chip list stays empty: it does not fall back to the shipped one.
        Setting::put('home_content', ['hero_trust' => ['Cash on delivery']]);
        $this->migration()->up();
        Setting::flushMemo();
        $this->assertSame([], home_content('hero_trust'));
    }

    public function test_it_can_be_undone(): void
    {
        $this->store();
        $before = [Setting::get('home_content'), Setting::get('theme')];

        $this->migration()->up();
        Setting::flushMemo();
        $this->migration()->down();
        Setting::flushMemo();

        $this->assertSame($before, [Setting::get('home_content'), Setting::get('theme')]);
    }

    public function test_a_shop_with_nothing_stored_is_left_alone(): void
    {
        $this->migration()->up();
        Setting::flushMemo();

        $this->assertNull(Setting::get('home_content'));
        $this->assertNull(Setting::get('theme'));
    }

    public function test_the_promise_badge_goes_and_the_row_shows_the_two_that_are_left(): void
    {
        Setting::put('home_content', [
            'show_promise' => true,
            'badge1_title' => 'Cash on Delivery', 'badge1_text' => 'Pay when you receive',
            'badge2_title' => 'Nationwide Shipping', 'badge2_text' => 'Delivered via Steadfast',
            'badge3_title' => 'Quality Assured', 'badge3_text' => 'Handpicked pieces',
        ]);

        $badge = require database_path('migrations/2026_12_27_231000_promise_badge_without_cash_on_delivery.php');
        $badge->up();
        Setting::flushMemo();

        $this->assertSame([
            ['title' => 'Nationwide Shipping', 'text' => 'Delivered via Steadfast'],
            ['title' => 'Quality Assured', 'text' => 'Handpicked pieces'],
        ], $this->badges());

        $badge->down();
        Setting::flushMemo();
        $this->assertSame('Cash on Delivery', Setting::get('home_content')['badge1_title']);
        $this->assertSame('Pay when you receive', Setting::get('home_content')['badge1_text']);
    }

    public function test_a_shop_that_never_wrote_its_badges_shows_no_cash_on_delivery_one(): void
    {
        $this->assertSame(['Nationwide Shipping', 'Quality Assured'], array_column($this->badges(), 'title'));
    }
}
