<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Support\Storefront\StyleGuide;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Owner, 2026-12-14: "Replace 'What it is made of' with how you can style
 * with it" — the notes are worked out from each piece's name, colours and
 * Details (config/style_guide.php), for every product, old and new.
 */
class StyleGuideTest extends TestCase
{
    use RefreshDatabase;

    private function piece(string $name, array $details = [], array $extra = []): Product
    {
        return Product::create(array_merge([
            'name' => $name, 'status' => 'published', 'price' => 1250,
            'manage_stock' => false, 'in_stock' => true,
            'custom_fields' => collect($details)->map(fn ($v, $k) => ['label' => $k, 'value' => $v, 'show' => true])->values()->all(),
        ], $extra));
    }

    private function tip(Product $product, string $key): ?string
    {
        return collect(StyleGuide::for($product)['tips'] ?? [])->firstWhere('key', $key)['text'] ?? null;
    }

    public function test_the_kind_of_piece_is_read_from_its_name(): void
    {
        $kinds = [
            'Pearl Radiance Statement Studs' => 'stud',
            'Crimson Blossom Geometric Statement Earrings' => 'drop',
            'Celestial Drop Moissanite Dangle Earrings' => 'drop',
            'Pearl Elegance Gold Hoop Earrings' => 'hoop',
            'Turquoise & Rose Heart Earrings' => 'earring',
            'Teardrop Brilliance 1ct Moissanite Pendant Necklace' => 'pendant',
            'Yellow Pear Drop Necklace and Earrings Set' => 'set',
            'Pavé Flower Pendant Necklace and Earrings Set' => 'set',
            'Luminous Bridal Cubic Zirconia Ensemble' => 'set',
            // A ring sold as a set of rings is still a ring.
            'Kyra Teardrop Cluster Ring Set' => 'ring_statement',
            'Azure Bloom Adjustable Cocktail Ring' => 'ring_statement',
            'Toi et Moi Pear Moissanite Bypass Ring' => 'ring',
            // Statement in the name, but worn as an engagement ring.
            'Moonstone Halo Statement Engagement Ring' => 'ring',
            'Prismatic Tennis Bracelet' => 'tennis',
            // "Drop" here is the cut, not an earring.
            'Baguette Crystal Drop Bracelet' => 'bracelet',
            'Golden Lotus Bangle' => 'bangle',
            'Silver Bell Anklet' => 'anklet',
        ];

        foreach ($kinds as $name => $kind) {
            $this->assertSame($kind, StyleGuide::type((new Product(["name" => $name]))->setRelation("categories", collect())->setRelation("category", null)), $name);
        }
    }

    public function test_a_name_that_says_nothing_falls_back_to_the_category(): void
    {
        $earrings = Category::create(['name' => 'Earrings', 'slug' => 'earrings', 'is_active' => true]);
        $mens = Category::create(['name' => 'Mens Bracelets', 'slug' => 'mens-bracelets', 'is_active' => true]);

        $this->assertSame('earring', StyleGuide::type($this->piece('Pearl Blossom Bridal Elegance', [], ['category_id' => $earrings->id])));
        $this->assertSame('mens_bracelet', StyleGuide::type($this->piece('Onyx Bead Stack', [], ['category_id' => $mens->id])));

        // Nothing to go on: no section, rather than generic advice.
        $this->assertNull(StyleGuide::for($this->piece('Midnight Garden')));
    }

    public function test_colours_come_from_the_products_own_colours_then_its_name_then_its_stone(): void
    {
        // One stone colour beside the metal tone.
        $blue = $this->piece('Pavé Flower Pendant Necklace and Earrings Set', ['Stone' => 'Cubic Zirconia', 'Finish' => 'Rhodium Plated'], ['colors' => ['Silver', 'Blue']]);
        $this->assertStringStartsWith('Let the blue lead', $this->tip($blue, 'colour'));
        $this->assertStringEndsWith('stands out on black, grey, white and cool colours.', $this->tip($blue, 'colour'));

        // Two stone colours are a multicolour piece, whatever the name says.
        $two = $this->piece('Pink Baguette Tennis Necklace and Earrings Set', ['Stone' => 'Cubic Zirconia'], ['colors' => ['Pink', 'Blue', 'Silver']]);
        $this->assertStringStartsWith('With several colours in one piece', $this->tip($two, 'colour'));

        // Only metal and neutral words recorded: the Stone line decides.
        $pearl = $this->piece('Luminous Pearl Drop Earrings', ['Stone' => 'Cubic Zirconia & Pearl', 'Finish' => 'Gold Plated'], ['colors' => ['White', 'Gold']]);
        $this->assertStringStartsWith('Pearls go with every colour', $this->tip($pearl, 'colour'));
        $this->assertStringEndsWith('sits naturally with warm colours.', $this->tip($pearl, 'colour'));

        // No colours at all: the name. "Rose Gold" is a metal, not a pink stone.
        $named = $this->piece('Emerald Radiance Square Studs', ['Stone' => 'Cubic Zirconia', 'Finish' => 'Rose Gold Plated']);
        $this->assertStringStartsWith('Green stones stand out', $this->tip($named, 'colour'));
        $this->assertStringEndsWith('repeat the second at least once.', $this->tip($named, 'colour'));

        $clear = $this->piece('Solitaire Brilliance 6mm Moissanite Studs', ['Stone' => 'Moissanite (D colour, VVS1)', 'Metal' => '925 Sterling Silver']);
        $this->assertStringStartsWith('Clear stones carry no colour', $this->tip($clear, 'colour'));
    }

    public function test_the_occasion_follows_the_piece_and_a_bridal_name(): void
    {
        $this->assertStringStartsWith('Easy for every day', $this->tip($this->piece('Pearl Scallop CZ Stud Earrings'), 'occasion'));
        $this->assertStringStartsWith('Made for evenings', $this->tip($this->piece('Feather Pearl Drop Earrings'), 'occasion'));
        $this->assertStringStartsWith('For weddings', $this->tip($this->piece('Pearl Cascade Bridal Earrings'), 'occasion'));
        $this->assertStringStartsWith('For weddings', $this->tip($this->piece('Turquoise Halo Oval Necklace Set'), 'occasion'));
        // A wedding ring is worn every day; the bridal note is for neck and ear.
        $this->assertStringStartsWith('Easy for every day', $this->tip($this->piece('Kyra Brilliance Zircon Wedding Ring'), 'occasion'));
    }

    public function test_the_product_page_carries_the_four_notes(): void
    {
        $studs = $this->piece('Petal Brilliance Moissanite Silver Studs', [
            'Stone' => 'Moissanite (D colour, VVS1)', 'Metal' => '925 Sterling Silver', 'Finish' => 'Rhodium Plated',
        ]);

        $this->get(route('product.show', $studs))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('product.style.heading', 'How to style it')
                ->where('product.style.type', 'stud')
                ->where('product.style.tips', fn ($tips) => collect($tips)->pluck('title')->all() === ['Wear it with', 'Pair it with', 'Colours', 'Where to wear it'])
                ->where('product.style.tips.0.icon', 'user'));
    }

    public function test_each_note_names_its_picture_and_the_piece_colours_it(): void
    {
        // Owner, 2026-12-14: "on how to style — can add some visuals?"
        $set = $this->piece('Aqua Radiance Bridal Necklace Set', ['Stone' => 'Cubic Zirconia', 'Finish' => 'Gold Plated'], ['colors' => ['Blue', 'Pink', 'Gold']]);
        $style = StyleGuide::for($set);
        $tips = collect($style['tips'])->keyBy('key');

        // The drawing is the piece's kind, and the occasion's outfit.
        $this->assertSame('set', $tips['wear']['art']);
        $this->assertSame('set', $tips['pair']['art']);
        $this->assertSame('bridal', $tips['occasion']['art']);

        // Drawn in its own metal and one colour per stone family it names.
        $this->assertSame(config('style_guide.tone_hex.gold'), $style['metal']);
        $this->assertSame([config('style_guide.palettes.blue.stone'), config('style_guide.palettes.pink.stone')], $style['stones']);

        // The Colours note shows the outfit colours its text names.
        $this->assertSame(['White', 'Ivory', 'Grey', 'Black'], array_column($tips['colour']['swatches'], 'name'));
        $this->assertMatchesRegularExpression('/^#[0-9A-F]{6}$/i', $tips['colour']['swatches'][0]['hex']);

        // No colours on the product: the Stone line decides what the stones look like.
        $pearl = StyleGuide::for($this->piece('Luminous Pearl Drop Earrings', ['Stone' => 'Cubic Zirconia & Pearl', 'Finish' => 'Rhodium Plated']));
        $this->assertSame([config('style_guide.palettes.pearl.stone')], $pearl['stones']);
        $this->assertSame(config('style_guide.tone_hex.silver'), $pearl['metal']);
    }

    public function test_every_swatch_is_a_colour_its_note_names(): void
    {
        $guide = config('style_guide');
        $texts = collect($guide['colours'])->map->text->all() + collect($guide['families'])->map->text->all()
            + ['default' => $guide['colour_default']];

        foreach ($guide['palettes'] as $key => $palette) {
            $this->assertArrayHasKey($key, $texts, "palette {$key} has no rule");
            $this->assertMatchesRegularExpression('/^#[0-9A-F]{6}$/i', $palette['stone']);
            $this->assertGreaterThanOrEqual(3, count($palette['swatches']), $key);
        }
        // Every colour rule and stone family has a palette to draw from.
        foreach (array_keys($texts) as $key) {
            $this->assertArrayHasKey($key, $guide['palettes']);
        }
        foreach (array_keys($guide['tones']) as $tone) {
            $this->assertArrayHasKey($tone, $guide['tone_hex']);
        }
    }

    public function test_every_rule_is_complete(): void
    {
        $guide = config('style_guide');

        foreach ($guide['types'] as $key => $type) {
            $this->assertNotFalse(@preg_match('~'.$type['match'].'~iu', ''), "bad pattern for {$key}");
            $this->assertNotEmpty($type['wear'], $key);
            $this->assertNotEmpty($type['pair'], $key);
            $this->assertArrayHasKey($type['occasion'], $guide['occasions'], $key);
        }
        foreach (['colours', 'families', 'tones'] as $group) {
            foreach ($guide[$group] as $key => $rule) {
                $this->assertNotFalse(@preg_match('~'.$rule['match'].'~iu', ''), "bad pattern for {$group}.{$key}");
                $this->assertNotEmpty($rule['text'], "{$group}.{$key}");
            }
        }
        foreach ($guide['categories'] as $type) {
            $this->assertArrayHasKey($type, $guide['types']);
        }
    }
}
