<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 1 Dec 2026: the missing Finish / Metal lines, filled from the owner's
 * answers (database/data/product-material-details.json), and "Zircon"
 * renamed "Cubic Zirconia".
 */
class ProductMaterialDetailsTest extends TestCase
{
    use RefreshDatabase;

    private function fill(): object
    {
        return require database_path('migrations/2026_12_01_100000_fill_product_material_details.php');
    }

    private function product(int $id, string $name, array $fields): Product
    {
        $product = Product::create([
            'name' => $name, 'slug' => 'p-'.$id, 'status' => 'published', 'price' => 1000,
            'manage_stock' => false, 'custom_fields' => $fields,
        ]);
        \DB::table('products')->where('id', $product->id)->update(['id' => $id]);

        return Product::findOrFail($id);
    }

    public function test_missing_lines_are_added_in_a_jewellers_order_and_can_be_undone(): void
    {
        $this->fill()->down();   // the migration already ran with the test database

        $pearl = $this->product(186, 'Emerald Pearls Dangle Earrings', [
            ['label' => 'Stone', 'value' => 'Cubic Zirconia & Pearl', 'show' => true],
        ]);
        $zircon = $this->product(242, 'Bohemian Violet Zircon Flower Earrings', [
            ['label' => 'Stone', 'value' => 'Zircon', 'show' => true],
        ]);
        // Already says its metal: only the finish is new, and it goes after it.
        $brass = $this->product(205, 'Pearl Radiance Statement Studs', [
            ['label' => 'Stone', 'value' => 'Cubic Zirconia & Pearl', 'show' => true],
            ['label' => 'Metal', 'value' => 'Brass', 'show' => true],
        ]);
        // Same id as a listed product, another piece: never touched.
        $other = $this->product(187, 'Some Other Piece', [['label' => 'Stone', 'value' => 'Zircon', 'show' => true]]);

        $this->fill()->up();

        $this->assertSame(
            [['Stone', 'Cubic Zirconia & Pearl'], ['Metal', 'Brass'], ['Finish', 'Rhodium Plated']],
            collect($pearl->fresh()->custom_fields)->map(fn ($f) => [$f['label'], $f['value']])->all(),
        );
        $this->assertSame(
            [['Stone', 'Cubic Zirconia'], ['Metal', 'Brass'], ['Finish', 'Rhodium Plated']],
            collect($zircon->fresh()->custom_fields)->map(fn ($f) => [$f['label'], $f['value']])->all(),
        );
        $this->assertSame(
            [['Stone', 'Cubic Zirconia & Pearl'], ['Metal', 'Brass'], ['Finish', 'Gold Plated']],
            collect($brass->fresh()->custom_fields)->map(fn ($f) => [$f['label'], $f['value']])->all(),
        );
        $this->assertSame('Zircon', $other->fresh()->custom_fields[0]['value']);
        $this->assertCount(1, $other->fresh()->custom_fields);

        // Twice changes nothing more.
        $this->fill()->up();
        $this->assertCount(3, $pearl->fresh()->custom_fields);
        $this->assertSame(3, \DB::table('product_detail_backups')->count());

        $this->fill()->down();
        $this->assertSame([['label' => 'Stone', 'value' => 'Zircon', 'show' => true]], $zircon->fresh()->custom_fields);
        $this->assertCount(1, $pearl->fresh()->custom_fields);
    }
}
