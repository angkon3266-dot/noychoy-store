<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Owner, 27 Dec 2026: the homepage should not open with "Jewelry in
 * Bangladesh". Only that part of the stored headline changes; the words after
 * the dash stay, a headline the owner wrote is left alone, and it can be undone.
 */
class HomepageHeroHeadlineMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration()
    {
        return require database_path('migrations/2026_12_28_000100_homepage_hero_headline.php');
    }

    private function heading(): ?string
    {
        Setting::flushMemo();

        return Setting::get('home_content')['hero_heading'] ?? null;
    }

    public function test_the_headline_changes_and_the_rest_of_it_stays(): void
    {
        Setting::put('home_content', ['hero_heading' => 'Jewelry in Bangladesh — Earrings, Necklace Sets & Bridal Jewelry', 'hero_eyebrow' => 'Unique as you are.']);

        $this->migration()->up();

        $this->assertSame('Made to be treasured — Earrings, Necklace Sets & Bridal Jewelry', $this->heading());
        $this->assertSame('Unique as you are.', Setting::get('home_content')['hero_eyebrow']);
    }

    public function test_it_can_be_undone(): void
    {
        $was = 'Jewelry in Bangladesh — Earrings, Necklace Sets & Bridal Jewelry';
        Setting::put('home_content', ['hero_heading' => $was]);

        $this->migration()->up();
        Setting::flushMemo();
        $this->migration()->down();

        $this->assertSame($was, $this->heading());
    }

    public function test_a_headline_the_owner_wrote_is_left_alone(): void
    {
        Setting::put('home_content', ['hero_heading' => 'Our own heading']);

        $this->migration()->up();

        $this->assertSame('Our own heading', $this->heading());
        $this->assertNull(Setting::get('copy_before_2026_12_28_hero_headline'));
    }

    public function test_nothing_stored_means_nothing_to_do(): void
    {
        $this->migration()->up();

        $this->assertNull(Setting::get('home_content'));
    }
}
