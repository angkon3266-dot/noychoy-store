<?php

use App\Models\Category;
use App\Models\Collection;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Services\ImageOptimizer;
use App\Services\MemberPricingService;
use App\Services\Meta\MetaProductMapper;
use App\Services\Meta\MetaSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

if (! function_exists('image_srcset')) {
    /**
     * A srcset for an uploaded image, from whatever variants exist on disk.
     *
     * Originals are stored at up to 1600px and most of the storefront was
     * handing that straight to the browser — a phone on a Bangladeshi mobile
     * connection downloading a desktop-sized picture for a tile 180px wide.
     * The 450 and 900 variants were already being generated; nothing ever
     * offered them.
     *
     * Returns null when no variant exists, so callers can fall back to `src`
     * alone rather than emitting a broken srcset.
     */
    function image_srcset(?string $urlOrPath, array $widths = [450, 900]): ?string
    {
        if (blank($urlOrPath)) {
            return null;
        }

        $parts = [];

        foreach ($widths as $w) {
            if ($url = image_variant($urlOrPath, $w)) {
                $parts[] = $url.' '.$w.'w';
            }
        }

        if (empty($parts)) {
            return null;
        }

        // The original is the largest option, for a big screen at 2x.
        $parts[] = $urlOrPath.' 1600w';

        return implode(', ', $parts);
    }
}

if (! function_exists('storefront_fonts')) {
    /**
     * The storefront's own typefaces: one variable file per family, cut by
     * scripts/build-fonts.mjs and kept in public/fonts (27 Dec 2026).
     *
     * @return array<int, array{family:string, file:string, weight:string}>
     */
    function storefront_fonts(): array
    {
        static $fonts = null;

        if ($fonts !== null) {
            return $fonts;
        }

        $list = resource_path('fonts/storefront.json');
        $rows = is_file($list) ? json_decode((string) file_get_contents($list), true) : null;

        // A row whose file is not on disk is left out rather than printed as a
        // rule that 404s: the page then falls back to the system font for that
        // family, which is what a missing font should look like.
        return $fonts = collect(is_array($rows) ? $rows : [])
            ->filter(fn ($row) => is_array($row) && filled($row['family'] ?? null) && filled($row['file'] ?? null)
                && is_file(public_path($row['file'])))
            ->values()->all();
    }
}

if (! function_exists('brand_font_preloads')) {
    /**
     * Font files worth fetching before the page's CSS asks for them.
     *
     * Two at most. The shop's name in the header (an 11 KB cut of its own), on
     * every page; and Inter while Appearance has the menu and product pages
     * set in it, because it is then the face of the prices and nearly all the
     * text on every page but the homepage. The others load when a page first
     * uses them, so they never stand in front of the product photo.
     *
     * @return array<int, string>
     */
    function brand_font_preloads(): array
    {
        $wanted = ['Playfair Wordmark'];
        if (theme('storefront_font', 'modern') === 'modern') {
            $wanted[] = 'Inter';
        }

        return collect(storefront_fonts())
            ->whereIn('family', $wanted)
            ->map(fn ($row) => asset($row['file']))
            ->values()->all();
    }
}

if (! function_exists('brand_font_css')) {
    /**
     * The @font-face rules themselves, to print into a <style> in <head>.
     *
     * A stylesheet link blocks first paint until it has come back; Lighthouse
     * put that at 170-180 ms on a phone (31 Oct 2026) for 8 KB of CSS that
     * every page needs. Inlined, there is nothing to wait for, and the
     * preloaded woff2 files are already on their way.
     */
    function brand_font_css(): ?string
    {
        static $css = false;

        if ($css !== false) {
            return $css;
        }

        // One rule per family since 27 Dec 2026 (storefront_fonts()). Before
        // that this printed the build's Bunny manifest: 116 rules, one per
        // weight per alphabet, about 30 KB of every page's HTML.
        if ($own = storefront_fonts()) {
            return $css = collect($own)->map(fn ($row) => sprintf(
                '@font-face{font-family:"%s";font-style:normal;font-weight:%s;font-display:swap;src:url("%s") format("woff2")}',
                $row['family'],
                $row['weight'] ?? '400 700',
                asset($row['file']),
            ))->implode("
");
        }

        // No cut fonts in this checkout: fall back to the build's manifest.
        // Only the storefront's own families: the manifest also holds the
        // printed thank-you card's typefaces, which no shopper page needs.
        $manifest = public_path('build/fonts-manifest.json');
        $styles = is_file($manifest)
            ? (json_decode((string) file_get_contents($manifest), true)['style']['familyStyles'] ?? null)
            : null;
        if (is_array($styles) && $styles !== []) {
            $own = array_diff_key($styles, array_flip(\App\Support\ThankYouCard::FONT_ALIASES));

            // The plugin writes a woff2 block AND a woff-only block for each
            // face; the later one wins, so every phone was fetching the bigger
            // .woff (2026-11-30). Every browser the shop supports reads woff2.
            $own = preg_replace('/@font-face\s*\{[^}]*format\("woff"\)[^}]*\}\s*/', '', array_filter($own, 'is_string'));

            return $css = trim(implode("\n", $own)) ?: null;
        }

        if (! ($url = brand_font_css_url())) {
            return $css = null;
        }

        $file = public_path(ltrim((string) parse_url($url, PHP_URL_PATH), '/'));

        return $css = is_file($file) ? trim((string) file_get_contents($file)) : null;
    }
}

if (! function_exists('brand_font_css_url')) {
    /**
     * URL of the built self-hosted brand font stylesheet, or null.
     *
     * Laravel's @fonts directive would also emit a <link rel=preload> for every
     * font file in the manifest — 18 of them here, about 268 KB, forced down
     * the wire before the hero image. That defeats the whole point of the
     * unicode-range splits: left alone, a browser fetches only the two or three
     * subsets the page actually uses. So we link the stylesheet and let it.
     *
     * The filename is content-hashed, so it caches forever and the manifest is
     * only read once per boot.
     *
     * The manifest records the path relative to `public/build`, normally
     * `assets/fonts-XXXX.css`. Builds between `2aca77b` and this fix wrote only
     * the basename, which resolved to `/build/fonts-XXXX.css` — a 404 on every
     * storefront page, so the site served no brand fonts at all. Both shapes
     * are accepted, and the file is confirmed to exist before its URL is
     * emitted: linking a stylesheet that isn't there buys nothing but a console
     * error and a wasted request.
     */
    function brand_font_css_url(): ?string
    {
        static $url = false;

        if ($url !== false) {
            return $url;
        }

        $manifest = public_path('build/fonts-manifest.json');

        if (! is_file($manifest)) {
            return $url = null;
        }

        $file = json_decode((string) file_get_contents($manifest), true)['style']['file'] ?? null;

        if (! is_string($file) || trim($file) === '') {
            return $url = null;
        }

        $file = ltrim(trim($file), '/');

        foreach ([$file, 'assets/'.$file] as $candidate) {
            if (is_file(public_path('build/'.$candidate))) {
                return $url = asset('build/'.$candidate);
            }
        }

        return $url = null;
    }
}

if (! function_exists('store_time')) {
    /**
     * A stored timestamp, moved into the shop's local wall clock for display.
     *
     * Timestamps are stored in UTC. Dhaka is UTC+6, so an order placed at 2am
     * local was stored under yesterday's date — and printing it raw tells the
     * customer their order was placed on the wrong day.
     */
    function store_time(?Carbon $at): ?Carbon
    {
        return $at?->copy()->setTimezone(config('store.timezone', 'Asia/Dhaka'));
    }
}

if (! function_exists('store_input_time')) {
    /**
     * A date or date-time typed into a form, read as the shop's wall clock and
     * returned in UTC, which is how it is stored and compared.
     *
     * Saved as typed, "expires 25 Dec" became midnight UTC: the code died at
     * 6 am in Dhaka that morning, while the page still said "until 25 Dec". A
     * bare date with $endOfDay runs to the last second of that Dhaka day.
     */
    function store_input_time(?string $typed, bool $endOfDay = false): ?Carbon
    {
        $typed = trim((string) $typed);
        if ($typed === '') {
            return null;
        }

        $at = Carbon::parse($typed, config('store.timezone', 'Asia/Dhaka'));
        if ($endOfDay && preg_match('/^\d{4}-\d{2}-\d{2}$/', $typed)) {
            $at = $at->endOfDay();
        }

        return $at->setTimezone(config('app.timezone', 'UTC'));
    }
}

if (! function_exists('store_day')) {
    /**
     * The first and last moment, in UTC, of a day picked in a filter. For
     * whereBetween: whereDate() compares UTC days, so a filter for the 23rd
     * missed everything before 6 am and took in the 24th's small hours.
     * Null when it is not a date, so a mangled address filters nothing.
     *
     * @return array{0: Carbon, 1: Carbon}|null
     */
    function store_day(mixed $day): ?array
    {
        if (! is_string($day) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $day, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return [store_input_time($day), store_input_time($day, endOfDay: true)];
    }
}

if (! function_exists('money')) {
    /** Format a value as store currency, e.g. ৳1,250. */
    function money($amount): string
    {
        return config('store.currency_symbol').number_format((float) $amount, 0);
    }
}

if (! function_exists('upload_limit_mb')) {
    /**
     * The real maximum file-upload size this server allows, in whole MB.
     * It's the smaller of php.ini's upload_max_filesize and post_max_size —
     * uploads larger than this are silently dropped before Laravel sees them
     * (the usual cause of "my video won't upload" on shared hosting).
     */
    function upload_limit_mb(): int
    {
        $toMb = function ($value): int {
            $value = trim((string) $value);
            if ($value === '') {
                return 0;
            }
            $unit = strtolower(substr($value, -1));
            $num = (float) $value;

            return (int) match ($unit) {
                'g' => $num * 1024,
                'm' => $num,
                'k' => ceil($num / 1024),
                default => ceil($num / 1048576), // bare bytes
            };
        };

        $limits = array_filter([
            $toMb(ini_get('upload_max_filesize')),
            $toMb(ini_get('post_max_size')),
        ]);

        return $limits ? max(1, (int) min($limits)) : 8;
    }
}

if (! function_exists('free_shipping_threshold')) {
    /**
     * Subtotal at or above which delivery is free, or null when the promise is
     * switched off entirely.
     *
     * This is the ONE place the number is resolved. The cart, the checkout and
     * the announcement bar all read it here, so the banner can never advertise
     * a threshold the checkout does not honour. Admin → Settings wins; the
     * env/config value is only the fallback for a fresh install.
     *
     * Zero and blank both mean "disabled" — a genuinely free-for-everyone
     * store is a free-shipping Offer, not a threshold of 0.
     */
    function free_shipping_threshold(): ?float
    {
        $value = Setting::get('free_shipping_threshold', config('store.shipping.free_threshold'));

        return is_numeric($value) && (float) $value > 0 ? (float) $value : null;
    }
}

if (! function_exists('announcement_messages')) {
    /**
     * Announcement-bar messages with the free-delivery promise resolved.
     *
     * A message containing {free_delivery} prints the live threshold. When the
     * promise is switched off the whole message is DROPPED rather than rendered
     * with a hole in it — that is the point: the bar cannot keep advertising
     * free delivery after the checkout stopped honouring it.
     *
     * @return array<int, string>
     */
    function announcement_messages(): array
    {
        $threshold = free_shipping_threshold();

        return array_values(array_filter(array_map(function ($message) use ($threshold) {
            $message = trim((string) $message);

            if (! str_contains($message, '{free_delivery}')) {
                return $message;
            }

            return $threshold === null ? '' : str_replace('{free_delivery}', money($threshold), $message);
        }, (array) (theme('announcement_messages') ?? []))));
    }
}

if (! function_exists('member_pricing')) {
    /** Shared MemberPricingService instance. */
    function member_pricing(): MemberPricingService
    {
        return app(MemberPricingService::class);
    }
}

if (! function_exists('offer_pricing')) {
    /** Shared OfferPricing instance — what a piece lists at once the live offers are counted. */
    function offer_pricing(): \App\Support\OfferPricing
    {
        return app(\App\Support\OfferPricing::class);
    }
}

if (! function_exists('is_member')) {
    /** Is a storefront customer logged in? */
    function is_member(): bool
    {
        return auth('customer')->check();
    }
}

if (! function_exists('theme')) {
    /**
     * Read a theme/appearance setting, falling back to config defaults.
     * theme() returns the full merged array; theme('key') returns one value.
     */
    function theme(?string $key = null, $default = null)
    {
        $saved = Setting::get('theme', []);
        $merged = array_merge(config('theme.defaults', []), is_array($saved) ? $saved : []);

        if ($key === null) {
            return $merged;
        }

        return $merged[$key] ?? $default;
    }
}

if (! function_exists('theme_asset')) {
    /** Resolve a stored theme asset path (logo/favicon) to a URL, or null. */
    function theme_asset(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        return Str::startsWith($path, ['http://', 'https://'])
            ? $path
            : Storage::disk('public')->url($path);
    }
}

if (! function_exists('store_name')) {
    /**
     * The store's display name. Prefers the admin-editable `store_name` setting,
     * falling back to config (env). Used for both storefront and admin branding
     * so a deployment never shows "Laravel".
     */
    function store_name(): string
    {
        return (string) (Setting::get('store_name') ?: config('store.name') ?: config('app.name'));
    }
}

if (! function_exists('page_content')) {
    /**
     * Editable footer-page content (privacy/terms/refund/contact), stored in the
     * `pages` setting and falling back to config/pages.php defaults.
     *
     * page_content('privacy') → ['title'=>..,'body'=>..]
     * page_content('privacy', 'title') → the title string
     */
    function page_content(string $page, ?string $field = null)
    {
        $saved = Setting::get('pages', []);
        $saved = is_array($saved) ? $saved : [];

        $merged = array_merge(
            (array) config('pages.'.$page, []),
            (array) ($saved[$page] ?? []),
        );

        if ($field === null) {
            return $merged;
        }

        $value = $merged[$field] ?? null;

        return ($value === null || $value === '') ? config('pages.'.$page.'.'.$field) : $value;
    }
}

if (! function_exists('home_content')) {
    /**
     * Read an editable homepage-content value, falling back to config defaults.
     * home_content() returns the full merged array; home_content('key') one value.
     */
    function home_content(?string $key = null, $default = null)
    {
        // The homepage builder's live preview renders an unsaved draft
        // (HomeController binds it for the admin who made it).
        $saved = app()->bound('home_content.preview') ? app('home_content.preview') : Setting::get('home_content', []);
        $merged = array_merge(config('home.defaults', []), is_array($saved) ? $saved : []);

        if ($key === null) {
            return $merged;
        }
        // Treat empty strings as "use default" so cleared fields fall back gracefully.
        $value = $merged[$key] ?? null;

        return ($value === null || $value === '') ? ($default ?? config('home.defaults.'.$key)) : $value;
    }
}

if (! function_exists('home_content_heading')) {
    /**
     * Render the hero heading with the configured "highlight" phrase wrapped
     * in an accent <span>. Returns safe HTML (caller uses {!! !!}).
     */
    function home_content_heading(string $highlightClass = 'text-gold-600'): string
    {
        $heading = (string) home_content('hero_heading');
        $highlight = trim((string) home_content('hero_highlight'));
        $safe = e($heading);

        if ($highlight !== '' && Str::contains($heading, $highlight)) {
            $safe = str_replace(
                e($highlight),
                '<span class="'.e($highlightClass).'">'.e($highlight).'</span>',
                $safe
            );
        }

        // "Jewelry in Bangladesh — Earrings, Necklace Sets & Bridal Jewelry"
        // filled a phone's whole first screen (owner, 2026-12-25). What follows
        // the dash is set small under the headline: the same words in the same
        // <h1> for a search engine, a headline for a shopper.
        if (preg_match('/^(.{6,}?)\s+[—–]\s+(.{3,})$/us', $safe, $m) && substr_count($m[1], '<span') === substr_count($m[1], '</span')) {
            $safe = $m[1].'<i class="sr-only"> — </i><small class="hero-tail">'.$m[2].'</small>';
        }

        return $safe;
    }
}

if (! function_exists('site_menu')) {
    /**
     * Resolved storefront navigation menu (max 2 levels).
     * Reads the admin-built menu from settings; falls back to a sensible
     * default built from active top-level categories when none is configured.
     *
     * @return array<int, array{label:string, url:string, new_tab:bool, children:array}>
     */
    function site_menu(): array
    {
        $stored = Setting::get('menu', null);

        if (is_array($stored) && ! empty($stored)) {
            return collect($stored)->map(fn ($i) => normalize_menu_item($i))->filter()->values()->all();
        }

        // Default: "Shop All" + active top-level categories as dropdowns.
        $cats = Category::query()->where('is_active', true)->get();
        $menu = [[
            'label' => 'Shop All', 'type' => 'link', 'url' => route('shop'), 'icon' => null, 'glyph' => 'discover',
            'new_tab' => false, 'badge' => null, 'view_all_mobile' => false, 'children' => [], 'columns' => [],
        ]];
        foreach ($cats->whereNull('parent_id')->where('slug', '!=', Category::PREBOOK)->sortBy('position') as $cat) {
            $children = $cats->where('parent_id', $cat->id)->sortBy('position')
                ->map(fn ($c) => ['label' => $c->name, 'url' => route('category.show', $c->slug), 'new_tab' => false])
                ->values()->all();
            $menu[] = [
                'label' => $cat->name,
                'icon' => null, 'glyph' => \App\Support\MenuIcon::for($cat->name),
                'type' => $children ? 'dropdown' : 'link',
                'url' => route('category.show', $cat->slug),
                'new_tab' => false, 'badge' => null, 'view_all_mobile' => true,
                'children' => $children, 'columns' => [],
            ];
        }

        return $menu;
    }
}

if (! function_exists('menu_target_url')) {
    /**
     * Resolve a menu entry's destination.
     *
     * A collection-targeted entry stores its URL at save time (see
     * MenuController::sanitize) so the storefront pays nothing; this only
     * back-fills an entry whose URL is missing — legacy rows, or a collection
     * picked before the URL was written.
     */
    function menu_target_url(array $entry, string $url): string
    {
        if ($url !== '' && $url !== '#') {
            return $url;
        }

        if (($entry['target'] ?? null) === 'collection' && ($id = (int) ($entry['collection_id'] ?? 0))) {
            $collection = Collection::find($id);

            return $collection ? route('collection.show', $collection->slug) : '#';
        }

        return $url;
    }
}

if (! function_exists('normalize_menu_item')) {
    /** Normalise one stored menu item to the full render shape (handles legacy data). */
    function normalize_menu_item(array $item): ?array
    {
        $label = trim((string) ($item['label'] ?? ''));
        if ($label === '') {
            return null;
        }

        // Legacy support: type 'category' + value (id) → resolve to a URL.
        $url = (string) ($item['url'] ?? '');
        if ($url === '' && ($item['type'] ?? '') === 'category') {
            $cat = Category::find((int) ($item['value'] ?? 0));
            $url = $cat ? route('category.show', $cat->slug) : '#';
        } elseif ($url === '') {
            $url = (string) ($item['value'] ?? '#');
        }

        $type = in_array($item['type'] ?? '', ['link', 'dropdown', 'mega'], true)
            ? $item['type']
            : (! empty($item['columns']) ? 'mega' : (! empty($item['children']) ? 'dropdown' : 'link'));

        $children = collect($item['children'] ?? [])->map(function ($c) {
            $cl = trim((string) ($c['label'] ?? ''));
            $cu = (string) ($c['url'] ?? $c['value'] ?? '#');

            $cu = menu_target_url($c, $cu);

            return $cl === '' ? null : [
                'label' => $cl, 'url' => $cu, 'new_tab' => (bool) ($c['new_tab'] ?? false),
                'target' => $c['target'] ?? 'custom',
                'collection_id' => isset($c['collection_id']) ? (int) $c['collection_id'] : null,
            ];
        })->filter()->values()->all();

        $columns = collect($item['columns'] ?? [])->map(function ($col) {
            $links = collect($col['links'] ?? [])->map(function ($l) {
                $ll = trim((string) ($l['label'] ?? ''));

                return $ll === '' ? null : [
                    'label' => $ll,
                    'url' => menu_target_url($l, (string) ($l['url'] ?? '#')),
                    'new_tab' => (bool) ($l['new_tab'] ?? false),
                    'target' => $l['target'] ?? 'custom',
                    'collection_id' => isset($l['collection_id']) ? (int) $l['collection_id'] : null,
                ];
            })->filter()->values()->all();

            return empty($links) && trim((string) ($col['heading'] ?? '')) === '' ? null
                : ['heading' => trim((string) ($col['heading'] ?? '')), 'links' => $links];
        })->filter()->values()->all();

        return [
            'label' => $label,
            'type' => $type,
            'url' => menu_target_url($item, $url) ?: '#',
            'new_tab' => (bool) ($item['new_tab'] ?? false),
            'badge' => ($item['badge'] ?? null) ?: null,
            // The admin's pick (or null), and the icon the menu draws.
            'icon' => ($item['icon'] ?? null) ?: null,
            'glyph' => \App\Support\MenuIcon::for($label, $item['icon'] ?? null),
            'view_all_mobile' => (bool) ($item['view_all_mobile'] ?? false),
            'target' => $item['target'] ?? 'custom',
            'collection_id' => isset($item['collection_id']) ? (int) $item['collection_id'] : null,
            'children' => $children,
            'columns' => $columns,
        ];
    }
}

if (! function_exists('color_hex')) {
    /** Best-effort hex for a colour name (for filter swatches). Null if unknown. */
    function color_hex(string $name): ?string
    {
        $key = strtolower(trim($name));
        $map = [
            'black' => '#111111', 'white' => '#ffffff', 'off white' => '#f4f1ea', 'offwhite' => '#f4f1ea',
            'red' => '#e11d48', 'maroon' => '#7f1d1d', 'burgundy' => '#7f1d1d',
            'blue' => '#1d4ed8', 'navy' => '#1e293b', 'sky blue' => '#7dd3fc', 'slate blue' => '#64748b', 'royal blue' => '#1d4ed8',
            'green' => '#16a34a', 'mint' => '#a7f3d0', 'olive' => '#6b7d3a', 'teal' => '#0d9488',
            'yellow' => '#facc15', 'mustard' => '#d4a017', 'gold' => '#b6863a',
            'orange' => '#f97316', 'pastel orange' => '#fdba74', 'biscuit' => '#e3c79a', 'beige' => '#e3d5b8', 'cream' => '#f5edda',
            'pink' => '#ec4899', 'purple' => '#7e22ce', 'plum' => '#7e22ce', 'brown' => '#8b5e3c', 'tan' => '#d2b48c',
            // In use on this catalogue and previously drawing a blank swatch.
            'turquoise' => '#30b8ad', 'rose' => '#e8828f', 'magenta' => '#c026d3',
            'grey' => '#9ca3af', 'gray' => '#9ca3af', 'silver' => '#c0c0c0', 'charcoal' => '#36454f',
        ];
        if (isset($map[$key])) {
            return $map[$key];
        }
        if (str_starts_with($key, 'multi')) {
            return 'multi';
        }
        // Allow raw hex values stored as the attribute value.
        if (preg_match('/^#?[0-9a-f]{6}$/i', $key)) {
            return '#'.ltrim($key, '#');
        }

        return null;
    }
}

if (! function_exists('meta_pixel_id')) {
    /**
     * Pixel ID — one editable home (Meta Integration → Tracking), with .env as
     * the deploy-time fallback for a fresh install.
     *
     * Appearance used to hold a second copy that lost this precedence contest.
     * Because the loser still rendered in its own form field, an admin could
     * read one Pixel ID on screen while a different one fired on the storefront
     * — which is exactly what happened. A setting with two editors has no
     * single answer to "what is it set to", so there is now only one.
     */
    function meta_pixel_id(): ?string
    {
        $id = app(MetaSettings::class)->pixelId() ?: config('meta.pixel_id');

        // Normalise "" (an unset env var) to null: callers gate the whole Pixel
        // snippet on this, and "not configured" should read as absent rather
        // than as a Pixel whose id happens to be blank.
        return filled($id) ? (string) $id : null;
    }
}

if (! function_exists('image_variant')) {
    /**
     * Public URL of a pre-generated downscaled sibling of a stored image
     * (see ImageOptimizer::variant()), or null when none exists.
     *
     * Accepts either a relative disk path or the full /storage URL the
     * accessors hand out. Deliberately a lookup only — it never generates,
     * so a page view costs one file stat, not an image encode.
     */
    function image_variant(?string $urlOrPath, int $width = 450): ?string
    {
        if (blank($urlOrPath)) {
            return null;
        }

        // Per-request memo: a homepage render asks for the same variants over
        // and over (each product card stats its 450 twice — src and srcset),
        // and every miss or hit is a filesystem stat. ~100+ stats per page
        // collapse to one per distinct file.
        static $memo = [];
        $key = $urlOrPath.'|'.$width;
        if (array_key_exists($key, $memo)) {
            return $memo[$key];
        }

        $path = Str::startsWith($urlOrPath, ['http://', 'https://', '/'])
            ? public_url_to_path($urlOrPath)
            : $urlOrPath;

        if (blank($path) || Str::startsWith($path, ['http://', 'https://'])) {
            return $memo[$key] = null; // remote image — nothing of ours to look up
        }

        $variant = app(ImageOptimizer::class)->variantPath($path, $width);

        return $memo[$key] = (Storage::disk('public')->exists($variant)
            ? Storage::disk('public')->url($variant)
            : null);
    }
}

if (! function_exists('plain_copy')) {
    /**
     * Strip the light-markdown the storefront renderer understands (headings,
     * **bold**, *italic*, [links](url), `ticks`) so the same copy reads clean
     * where only plain text is wanted — the pre-hydration SEO shell, meta
     * descriptions, catalogue feeds. Bullets keep their dash; that reads fine
     * as text.
     */
    function plain_copy(?string $text): string
    {
        $text = (string) $text;
        $text = preg_replace('/^[ \t]{0,3}#{1,6}[ \t]+/m', '', $text);
        $text = preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $text);
        $text = preg_replace('/\*\*([^*]+)\*\*/', '$1', $text);
        $text = preg_replace('/(?<![\w*])\*([^*\n]+)\*(?![\w*])/', '$1', $text);
        $text = preg_replace('/(?<![\w_])_([^_\n]+)_(?![\w_])/', '$1', $text);
        $text = str_replace('`', '', $text);

        return trim($text);
    }
}

if (! function_exists('feed_description')) {
    /**
     * A product description as plain prose, for a catalogue feed.
     *
     * Descriptions are authored in the light-markdown the storefront renders.
     * Google and Meta both print this field verbatim, so the syntax would reach
     * the shopper with the words. Structure survives — headings become their
     * own line, bullets become real ones — and only the punctuation goes.
     *
     * Shared by both feeds and the Graph sync so one product reads the same
     * everywhere it is listed.
     */
    function feed_description(Product $product, int $max = 4900): string
    {
        $text = plain_copy(strip_tags((string) (
            $product->description ?: $product->short_description ?: $product->name
        )));

        $text = preg_replace('/^[ \t]{0,3}[-*+][ \t]+/m', '• ', $text);
        $text = preg_replace('/\n{3,}/', "\n\n", $text);
        $text = trim($text) ?: (string) $product->name;

        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max)) : $text;
    }
}

if (! function_exists('ascii_digits')) {
    /**
     * Bangla (০–৯), Arabic-Indic (٠–٩) and Persian (۰–۹) digits → 0–9.
     * A Bangla keyboard types "০১৭…" for a phone number (4 Dec 2026).
     */
    function ascii_digits(?string $value): string
    {
        return strtr((string) $value, [
            '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);
    }
}

if (! function_exists('bd_phone')) {
    /**
     * Normalise any Bangladeshi mobile number to the bare local 11-digit form
     * "01XXXXXXXXX" — strips spaces, dashes, and a +880 / 880 country prefix,
     * and reads Bangla digits ("০১৭…") as 0–9.
     * Best-effort: returns the cleaned digits even if not a perfect match.
     */
    function bd_phone(?string $phone): string
    {
        $d = preg_replace('/\D/', '', ascii_digits($phone)) ?? '';

        if (str_starts_with($d, '880')) {
            $d = substr($d, 3);
        }
        if (strlen($d) === 10 && str_starts_with($d, '1')) {
            $d = '0'.$d; // 1XXXXXXXXX → 01XXXXXXXXX
        }

        return $d;
    }
}

if (! function_exists('wa_phone')) {
    /**
     * International form for WhatsApp / wa.me links: 8801XXXXXXXXX, no plus.
     * Numbers are stored locally as 01XXXXXXXXX; this converts at the boundary,
     * the same way SmsService does for the SMS gateway.
     */
    function wa_phone(?string $phone): string
    {
        $d = bd_phone($phone);

        return $d === '' ? '' : '880'.ltrim($d, '0');
    }
}

if (! function_exists('tel_link')) {
    /**
     * A tel: link for a customer.
     *
     * Uses the full international form with a leading + so the number dials
     * correctly from a desktop softphone or a phone roaming abroad, where a
     * local 01… number has no country to belong to.
     */
    function tel_link(?string $phone): ?string
    {
        $to = wa_phone($phone);

        return $to === '' ? null : 'tel:+'.$to;
    }
}

if (! function_exists('wa_link')) {
    /** A wa.me link for a customer, optionally pre-filling the first message. */
    function wa_link(?string $phone, ?string $message = null): ?string
    {
        $to = wa_phone($phone);
        if ($to === '') {
            return null;
        }

        return 'https://wa.me/'.$to.(filled($message) ? '?text='.rawurlencode($message) : '');
    }
}

if (! function_exists('meta_content_id')) {
    /**
     * The Meta content id for a product (optionally a variant). This MUST equal
     * the catalog item's retailer_id so Pixel/CAPI events link to catalog
     * products (retargeting / Advantage+). Delegates to MetaProductMapper so
     * there is a single source of truth: "prod-{id}" / "prod-{id}-var-{vid}".
     */
    function meta_content_id(Product $product, ?ProductVariant $variant = null): string
    {
        return app(MetaProductMapper::class)->retailerId($product, $variant);
    }
}

if (! function_exists('youtube_id')) {
    /**
     * Extract the 11-char video id from any YouTube URL form, or null.
     *
     * youtube.com/live/ID is what YouTube's share button gives for a live
     * stream or its recording. Missed here, video_meta() typed it as a file
     * with the watch page as its source, which no <video> can play and the
     * product page's CSP refuses to load anyway.
     */
    function youtube_id(string $url): ?string
    {
        if (preg_match('~(?:youtu\.be/|youtube\.com/(?:watch\?v=|embed/|shorts/|live/|v/))([A-Za-z0-9_-]{11})~', $url, $m)) {
            return $m[1];
        }
        if (preg_match('~^[A-Za-z0-9_-]{11}$~', trim($url))) {
            return trim($url);
        }

        return null;
    }
}

if (! function_exists('video_meta')) {
    /**
     * Normalise a video reference (YouTube/Vimeo URL or a stored file path)
     * into a render-ready shape.
     *
     * @return array{type:string, embed:?string, thumb:?string, src:?string}|null
     */
    function video_meta(?string $url): ?array
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        if ($id = youtube_id($url)) {
            return [
                'type' => 'youtube',
                'embed' => "https://www.youtube.com/embed/{$id}",
                'thumb' => "https://i.ytimg.com/vi/{$id}/hqdefault.jpg",
                'src' => null,
            ];
        }

        // Vimeo
        if (preg_match('~vimeo\.com/(?:video/)?(\d+)~', $url, $m)) {
            return ['type' => 'vimeo', 'embed' => "https://player.vimeo.com/video/{$m[1]}", 'thumb' => null, 'src' => null];
        }

        // Stored / uploaded file (mp4, webm…) — relative path on public disk or absolute URL.
        $src = Str::startsWith($url, ['http://', 'https://', '/'])
            ? $url
            : Storage::disk('public')->url($url);

        // A still beside the file, same name with .webp or .jpg, is its
        // poster: the frame shown before a byte of video has arrived, and
        // what a phone shows instead of the whole clip (Home.jsx). Nothing
        // generates it here — an uploaded frame or an exported still is
        // dropped next to the video.
        $thumb = null;
        if (! Str::startsWith($url, ['http://', 'https://', '/'])) {
            $base = preg_replace('/\.[a-z0-9]+$/i', '', $url);
            foreach (['.webp', '.jpg', '.jpeg', '.png'] as $ext) {
                if (Storage::disk('public')->exists($base.$ext)) {
                    $thumb = Storage::disk('public')->url($base.$ext);
                    break;
                }
            }
        }

        return ['type' => 'file', 'embed' => null, 'thumb' => $thumb, 'src' => $src];
    }
}

if (! function_exists('resolve_media')) {
    /**
     * Resolve an image posted by <x-media-field> into a stored public-disk path.
     * Device upload wins; otherwise a companion "{field}_url" (media-library pick
     * or remote URL) is imported. Library picks that already live on our public
     * disk are reused in place (no wasteful re-copy). Returns null if neither.
     */
    function resolve_media(Request $request, string $field, string $dir = 'uploads'): ?string
    {
        if ($request->hasFile($field)) {
            return app(ImageOptimizer::class)->storeWebp($request->file($field), $dir);
        }

        $url = trim((string) $request->input($field.'_url', ''));
        if ($url === '') {
            return null;
        }

        // A pick from our own library — map the public URL back to its stored path.
        if ($existing = public_url_to_path($url)) {
            return $existing;
        }

        // A remote URL (e.g. pasted from elsewhere) — download & optimise a copy.
        return app(ImageOptimizer::class)->storeWebpFromUrl($url, $dir);
    }
}

if (! function_exists('public_url_to_path')) {
    /**
     * If a URL points at a file on our own "public" disk, return its relative
     * storage path (so it can be reused without copying); otherwise null.
     */
    function public_url_to_path(string $url): ?string
    {
        $base = rtrim(Storage::disk('public')->url(''), '/').'/';
        $path = null;

        if (Str::startsWith($url, $base)) {
            $path = Str::after($url, $base);
        } elseif (Str::startsWith($url, '/storage/')) {
            $path = Str::after($url, '/storage/');
        }

        if ($path === null) {
            return null;
        }

        $path = urldecode($path);

        return Storage::disk('public')->exists($path) ? $path : null;
    }
}
