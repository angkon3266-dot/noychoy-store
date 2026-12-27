<?php

namespace App\Support;

use App\Http\Controllers\Shop\HomeController;
use App\Models\Setting;
use App\Services\ImageOptimizer;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Who uses a file in the media library.
 *
 * One file can stand in several places: duplicating a product copies the path
 * and not the file, and the library lets the same picture be picked again for
 * a category, a collection or the homepage. Deleting it for one of them used
 * to take it from all the others, and turning it into WebP or stamping a
 * watermark left every place but products, categories and settings pointing at
 * a file that was gone. Anything that removes or renames a stored file goes
 * through here.
 */
class MediaUsage
{
    /**
     * Every column that can name a stored file: table => [columns, what the
     * owner calls it]. Some hold a bare path, some JSON or HTML with the path
     * or its /storage address inside, so they are all searched as text.
     *
     * A new column that holds a picture belongs in this list.
     */
    public const PLACES = [
        'product_images' => [['path'], 'a product'],
        'products' => [['cutout_image', 'video_urls', 'content_sections', 'description'], 'a product'],
        'categories' => [['image'], 'a category'],
        'collections' => [['image'], 'a collection'],
        'offers' => [['image'], 'an offer'],
        'looks' => [['image'], 'a look'],
        'landing_pages' => [['blocks', 'og_image'], 'a landing page'],
        'guides' => [['body'], 'a buying guide'],
        'content_templates' => [['sections'], 'a story template'],
        'product_story_backups' => [['content_sections'], 'a saved product story'],
        'reviews' => [['photos'], 'a review'],
        'customer_notifications' => [['image', 'icon'], 'a notification'],
        'drip_steps' => [['image'], 'a message'],
        'purchase_order_items' => [['image_url'], 'a purchase order'],
        'settings' => [['value'], 'the homepage or shop settings'],
    ];

    /**
     * What does not stop the owner deleting a file from the library: a gallery
     * lets the photo go with it, and the rest are records no shopper opens.
     */
    public const BEHIND_THE_SCENES = [
        'product_images', 'product_story_backups', 'customer_notifications', 'drip_steps', 'purchase_order_items',
    ];

    /** Where the file is used, in the owner's words; null when nowhere is. */
    public static function placeOf(string $path, array $except = []): ?string
    {
        foreach (self::PLACES as $table => [$columns, $label]) {
            if (in_array($table, $except, true)) {
                continue;
            }
            foreach (self::rowsNaming($table, $columns, $path) as $row) {
                foreach ($columns as $column) {
                    if (self::names((string) $row->{$column}, $path)) {
                        return $label;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Everything the shop names, as one text to look file paths up in — for
     * the library page, which asks about every file at once.
     */
    public static function haystack(): string
    {
        $text = '';
        foreach (self::PLACES as $table => [$columns]) {
            foreach (DB::table($table)->get($columns) as $row) {
                foreach ($columns as $column) {
                    if (filled($row->{$column})) {
                        $text .= self::plain((string) $row->{$column})."\n";
                    }
                }
            }
        }

        return $text;
    }

    /**
     * Delete a stored file, and its smaller copies, unless something still uses
     * it. Call this once the row that let go of it is saved.
     */
    public static function deleteIfUnused(?string $path): bool
    {
        if (blank($path) || str_starts_with($path, 'http') || self::placeOf($path) !== null) {
            return false;
        }

        self::delete($path);

        return true;
    }

    /** Delete a stored file together with the smaller copies made from it. */
    public static function delete(string $path): void
    {
        $optimizer = app(ImageOptimizer::class);

        Storage::disk('public')->delete([
            $path,
            $optimizer->variantPath($path, 450),
            $optimizer->variantPath($path, 900),
        ]);
    }

    /** Point everything that names $old at $new. */
    public static function repoint(string $old, string $new): void
    {
        $swap = [$old => $new, self::escaped($old) => self::escaped($new)];

        foreach (self::PLACES as $table => [$columns]) {
            $key = $table === 'settings' ? 'key' : 'id';
            foreach (self::rowsNaming($table, $columns, $old, [$key]) as $row) {
                $changes = [];
                foreach ($columns as $column) {
                    $value = (string) $row->{$column};
                    if (($swapped = strtr($value, $swap)) !== $value) {
                        $changes[$column] = $swapped;
                    }
                }
                if ($changes) {
                    DB::table($table)->where($key, $row->{$key})->update($changes);
                }
            }
        }

        // Pages built before the move name a file that is about to go.
        Cache::forget('settings.all');
        Setting::flushMemo();
        Cache::forget(HomeController::CACHE_KEY);
        DailyDeals::flushCache();
    }

    /**
     * Rows that may name the file. Matched on the file's own name, which reads
     * the same whether or not JSON escaped the slashes before it.
     */
    private static function rowsNaming(string $table, array $columns, string $path, array $extra = [])
    {
        $like = '%'.addcslashes(basename($path), '%_\\').'%';
        $escape = DB::connection()->getDriverName() === 'sqlite' ? " escape '\\'" : '';
        $grammar = DB::connection()->getQueryGrammar();

        return DB::table($table)->where(function (Builder $q) use ($columns, $like, $escape, $grammar) {
            foreach ($columns as $column) {
                $q->orWhereRaw($grammar->wrap($column).' like ?'.$escape, [$like]);
            }
        })->get([...$extra, ...$columns]);
    }

    private static function names(string $value, string $path): bool
    {
        return str_contains(self::plain($value), $path);
    }

    private static function plain(string $value): string
    {
        return str_replace('\\/', '/', $value);
    }

    private static function escaped(string $path): string
    {
        return str_replace('/', '\\/', $path);
    }
}
