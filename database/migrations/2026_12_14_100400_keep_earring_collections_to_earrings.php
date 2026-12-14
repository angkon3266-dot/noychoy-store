<?php

use App\Models\Category;
use App\Models\Collection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Storage;

/**
 * Owner, 2026-12-14: Pearl Edit and Bridal & Festive sit under the Earrings
 * menu, so they hold earrings only ("Yes, earrings only"). On production that
 * takes out the Halo Pearl ring #352, the Toi et Moi moissanite ring #353 and
 * the sets #354, #356, #357 — anything not listed on the Earrings category
 * page (Earrings or one of its sub-categories).
 *
 * The removed rows (with their position) go to
 * storage/app/earring-collections-backup-2026-12-14.json first.
 */
return new class extends Migration
{
    private const COLLECTIONS = ['pearl-edit', 'bridal-festive'];

    public function up(): void
    {
        $earrings = Category::where('slug', 'earrings')->first();
        if (! $earrings) {
            return;
        }
        // Drafts count too: only the piece's category decides, never its status.
        $tree = $earrings->children()->pluck('id')->push($earrings->id);
        $earringIds = \App\Models\Product::query()
            ->where(fn ($q) => $q->whereIn('category_id', $tree)
                ->orWhereHas('categories', fn ($c) => $c->whereIn('categories.id', $tree)))
            ->pluck('id')->all();

        $backup = [];
        foreach (Collection::whereIn('slug', self::COLLECTIONS)->get() as $collection) {
            $remove = $collection->products()->whereNotIn('products.id', $earringIds)->get();
            if ($remove->isEmpty()) {
                continue;
            }
            $backup[$collection->slug] = $remove->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'position' => $p->pivot->position])->all();
            $collection->products()->detach($remove->pluck('id')->all());
            $collection->touch();
        }

        if ($backup) {
            Storage::put('earring-collections-backup-2026-12-14.json', json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }
    }

    public function down(): void
    {
        // Put back by hand from storage/app/earring-collections-backup-2026-12-14.json.
    }
};
