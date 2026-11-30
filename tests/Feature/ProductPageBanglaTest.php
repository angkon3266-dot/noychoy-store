<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * 1 Dec 2026 (owner): the "Know your piece" tiles and explainers read in
 * Bangla first, the design line stays English; "কেন আমাদের থেকে কিনবেন?"
 * shows on every product.
 */
class ProductPageBanglaTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $sections, string $slug = 'bangla-piece'): Product
    {
        return Product::create([
            'name' => 'Turquoise & Rose Heart Earrings', 'slug' => $slug, 'status' => 'published',
            'price' => 1250, 'manage_stock' => false, 'in_stock' => true, 'content_sections' => $sections,
        ]);
    }

    public function test_the_tiles_and_explainers_carry_their_bangla_and_the_design_line_stays_english(): void
    {
        $product = $this->product([
            ['media' => 'auto', 'image' => '', 'heading' => 'Heart Beneath Petals', 'body' => 'A fan of pink petals.', 'layout' => 'left'],
        ]);
        $product->update(['custom_fields' => [
            ['label' => 'Stone', 'value' => 'Cubic Zirconia & Pearl', 'show' => true],
            ['label' => 'Earring Size', 'value' => '2.4 cm', 'show' => true],
            ['label' => 'Stone', 'value' => 'Moissanite (D colour, VVS1)', 'show' => true],
        ]]);

        $this->get(route('product.show', $product))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                // The design line is English only (owner: "keep this part english everywhere").
                ->where('product.guide.story', ['heading' => 'Heart Beneath Petals', 'body' => 'A fan of pink petals.'])
                ->where('product.guide.specs.0.label_bn', 'পাথর')
                ->where('product.guide.specs.0.value_bn', 'কিউবিক জিরকোনিয়া ও মুক্তা')
                ->where('product.guide.specs.1.label_bn', 'কানের দুলের মাপ')
                ->where('product.guide.specs.1.value_bn', '২.৪ সেমি')
                // Grading marks stay as they are printed on the card.
                ->where('product.guide.specs.2.value_bn', 'ময়সানাইট (D কালার, VVS1)')
                ->where('product.guide.notes.cz.bn.title', 'কিউবিক জিরকোনিয়া (CZ)')
                ->has('product.guide.notes.cz.bn.points', 3)
                ->where('product.guide.scale.0.label_bn', 'হীরা'));
    }

    public function test_every_explainer_has_its_bangla_with_the_same_number_of_points(): void
    {
        foreach (config('jewelry_guide.entries') as $key => $entry) {
            $bn = config('jewelry_guide_bn.entries')[$key] ?? null;

            $this->assertNotNull($bn, "no Bangla for {$key}");
            $this->assertCount(count($entry['points']), $bn['points'], "points differ for {$key}");
            $this->assertSame(isset($entry['care']), isset($bn['care']), "care differs for {$key}");
            $this->assertTrue(\App\Support\Locale::looksBangla($bn['summary']), "summary of {$key} is not Bangla");
        }
    }

    public function test_the_why_buy_list_fills_an_empty_saved_list_and_never_replaces_a_written_one(): void
    {
        $fill = require database_path('migrations/2026_12_01_120000_show_why_buy_from_us_on_every_product.php');

        // The live store's state: a saved theme with an empty list.
        Setting::put('theme', ['primary' => '#000000', 'pdp_points_heading' => 'Why buy from Us', 'pdp_points' => []]);
        $fill->up();

        $this->assertSame('কেন আমাদের থেকে কিনবেন?', theme('pdp_points_heading'));
        $this->assertCount(8, theme('pdp_points'));
        $this->assertSame('#000000', theme('primary'));

        $this->get(route('product.show', $this->product([])))
            ->assertInertia(fn (Assert $page) => $page
                ->where('pdpPoints.heading', 'কেন আমাদের থেকে কিনবেন?')
                ->has('pdpPoints.items', 8)
                ->where('pdpPoints.items.4.title', 'ক্যাশ অন ডেলিভারি'));

        // A list the owner wrote is theirs.
        Setting::put('theme', ['pdp_points_heading' => 'Mine', 'pdp_points' => [['icon' => 'gift', 'title' => 'My own line', 'text' => '']]]);
        $fill->up();

        $this->assertSame('Mine', theme('pdp_points_heading'));
        $this->assertCount(1, theme('pdp_points'));
    }
}
