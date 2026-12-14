<?php

use App\Models\Product;
use App\Models\Setting;
use App\Services\ImageOptimizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Storage;

/**
 * The Signature homepage's hero photo, as in the owner's Figma: the worn shot
 * of the Grand Pearl Cascade Bridal Set (owner, 2026-12-14: "add the Grand
 * Pearl Cascade photo as the first hero slide").
 *
 * The slide points at the product's own main photo, as several live slides
 * already do; removing the slide in the admin never deletes its file. Skipped
 * when the product or its photo is missing, or when the slide is already
 * there. down() takes it out again.
 */
return new class extends Migration
{
    private const SLUG = 'grand-pearl-cascade-bridal-set';

    private function image(): ?string
    {
        $product = Product::where('slug', self::SLUG)->first();
        // The main photo (the worn shot), not position 0 (a flat lay):
        // images() sorts by position, so the order is replaced, not added to.
        $path = $product?->images()->reorder()->orderByDesc('is_primary')->orderBy('position')->value('path');

        return $path && Storage::disk('public')->exists($path) ? $path : null;
    }

    public function up(): void
    {
        if (! $path = $this->image()) {
            return;
        }

        $home = Setting::get('home_content');
        $home = is_array($home) ? $home : [];
        $slides = array_values((array) ($home['hero_slides'] ?? []));

        if (collect($slides)->contains(fn ($s) => ($s['image'] ?? null) === $path)) {
            return;
        }

        array_unshift($slides, [
            'image' => $path,
            'link' => '/product/'.self::SLUG,
            'alt' => 'Grand Pearl Cascade Bridal Set — pearl necklace and earrings, worn',
        ]);
        $home['hero_slides'] = $slides;
        Setting::put('home_content', $home);

        // The 450/900 px copies the hero's srcset and preload ask for.
        try {
            $optimizer = app(ImageOptimizer::class);
            $optimizer->variant($path, 450);
            $optimizer->variant($path, 900);
        } catch (\Throwable) {
            // The full-size photo still serves.
        }
    }

    public function down(): void
    {
        $home = Setting::get('home_content');
        if (! is_array($home) || ! ($path = $this->image())) {
            return;
        }

        $home['hero_slides'] = collect($home['hero_slides'] ?? [])
            ->reject(fn ($s) => ($s['image'] ?? null) === $path && ($s['link'] ?? null) === '/product/'.self::SLUG)
            ->values()->all();
        Setting::put('home_content', $home);
    }
};
