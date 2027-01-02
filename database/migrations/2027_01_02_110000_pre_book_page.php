<?php

use App\Models\Category;
use App\Models\Offer;
use Illuminate\Database\Migrations\Migration;

/**
 * The Pre-book page (owner, 2 Jan 2027: "a new page where I can add items that
 * are pre book only and that won't show to shop all page"). It is a category
 * like Stock Clearance Sale, hidden from Shop All, whose page is /pre-book.
 * The thank-you card promises "Save 15% on pre-book pieces": an ordinary offer
 * on the category, so the cards, the cart and the feeds all show that price.
 *
 * Only on a shop that is already running; a new install has no categories yet.
 */
return new class extends Migration
{
    private const OFFER = 'Save 15% on pre-book pieces';

    public function up(): void
    {
        if (! Category::query()->exists()) {
            return;
        }

        $category = Category::firstOrNew(['slug' => Category::PREBOOK]);
        $category->fill([
            'name' => $category->name ?: 'Pre-book',
            'description' => $category->description ?: 'Book these pieces before they arrive and save 15%.',
            'position' => $category->exists ? $category->position : (int) Category::max('position') + 1,
            'is_active' => true,
            'is_preorder' => true,
            'hide_from_shop' => true,
        ])->save();

        Offer::firstOrCreate(['title' => self::OFFER], [
            'type' => 'order_percent',
            'percent' => 15,
            'applies_to' => 'categories',
            'category_ids' => [$category->id],
            'badge_label' => 'Pre-book 15% off',
            'members_only' => false,
            'show_on_pdp' => true,
            'is_active' => true,
            'sort' => (int) Offer::max('sort') + 1,
        ]);
    }

    public function down(): void
    {
        Offer::where('title', self::OFFER)->get()->each->delete();
        Category::where('slug', Category::PREBOOK)->delete();
    }
};
