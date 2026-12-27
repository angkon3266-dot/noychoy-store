<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Shop\HomeController;
use App\Models\Category;
use App\Models\Review;
use App\Models\Setting;
use App\Services\ImageOptimizer;
use App\Services\StorefrontFilters;
use App\Support\MediaUsage;
use App\Support\SocialLinks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class AppearanceController extends Controller
{
    /** Pictures this save replaced; removed at the end if nothing else shows them. */
    protected array $letGo = [];

    public function index(StorefrontFilters $filters)
    {
        $home = home_content();
        $homeBlocks = \App\Support\HomeLayout::withIds((array) ($home['sections'] ?? []));

        return view('admin.appearance', [
            'theme' => theme(),
            'home' => $home,
            // The homepage builder: custom sections with ids, every section in
            // page order, and what its pickers choose from.
            'homeBlocks' => $homeBlocks,
            'homeOrder' => \App\Support\HomeLayout::order($homeBlocks, (array) ($home['section_order'] ?? [])),
            'homeProducts' => \App\Models\Product::published()->with('images')->orderBy('name')->get(['id', 'name'])
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'thumb' => $p->thumbnail ? (image_variant($p->thumbnail) ?: $p->thumbnail) : null])->values(),
            'homeCollections' => \App\Models\Collection::active()->orderBy('name')->get(['id', 'name']),
            // Every tag in use, for the hero's "products with this tag" choice.
            'homeTags' => \App\Models\Product::published()->whereNotNull('tags')->where('tags', '!=', '')->pluck('tags')
                ->flatMap(fn ($t) => explode(',', (string) $t))->map(fn ($t) => trim($t))->filter()
                ->unique(fn ($t) => mb_strtolower($t))->sort(SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'homeTemplates' => config('theme.homepage_templates'),
            'allCategories' => Category::orderBy('name')->get(['id', 'name']),
            // Collections offered to the menu, so an occasion tile can point at
            // a real curated page instead of dead-ending on the whole shop.
            'menuCollections' => \App\Models\Collection::active()->orderBy('name')->get(['id', 'name', 'slug'])
                ->map(fn ($c) => ['name' => $c->name, 'url' => route('collection.show', $c->slug)]),
            // For the section builder's "Customer reviews" block picker.
            'recentReviews' => Review::approved()->with('product:id,name')
                ->latest()->take(150)->get(['id', 'product_id', 'author_name', 'rating', 'title', 'body']),
            'filterConfig' => $filters->config(),
            'filterAttributes' => $filters->discoverAttributes(),
            'filterCustomFields' => $filters->discoverCustomFields(),
            'filterOverrides' => $filters->overrides(),
            'overridablePages' => $filters->overridablePages(),
            'discoverTiles' => Setting::get('discover_tiles', []),
        ]);
    }

    public function update(Request $request, ImageOptimizer $optimizer)
    {
        // An @handle, or a link typed without https://, becomes the full
        // address before it is checked, so the box shows what gets linked.
        foreach (array_keys(SocialLinks::PLATFORMS) as $platform) {
            if ($request->has($key = SocialLinks::key($platform))) {
                $request->merge([$key => SocialLinks::normalise($request->input($key), $platform)]);
            }
        }

        $data = $request->validate([
            'primary' => ['nullable', 'string', 'max:9'],
            'accent' => ['nullable', 'string', 'max:9'],
            'background' => ['nullable', 'string', 'max:9'],
            'text' => ['nullable', 'string', 'max:9'],
            'card_photo_seconds' => ['nullable', 'in:0,1,1.5,2,3,4'],
            'button_from' => ['nullable', 'regex:/^#[0-9a-f]{6}$/i'],
            'button_to' => ['nullable', 'regex:/^#[0-9a-f]{6}$/i'],
            'button_ink' => ['nullable', 'regex:/^#[0-9a-f]{6}$/i'],
            'button_style' => ['nullable', 'in:gradient,solid'],
            'product_first_tab' => ['nullable', 'in:description,reviews'],
            'font_heading' => ['nullable', 'string', 'max:60'],
            'font_heading_src' => ['nullable', 'in:google,custom'],
            'font_body' => ['nullable', 'string', 'max:60'],
            'font_body_src' => ['nullable', 'in:google,custom'],
            // Validate by filename extension, not MIME: fileinfo often reports
            // woff2/otf as application/octet-stream, which made `mimes` reject them
            // and silently revert the whole Appearance save (font "lost").
            'font_heading_file' => ['nullable', 'file', 'extensions:woff,woff2,ttf,otf', 'max:8192'],
            'font_body_file' => ['nullable', 'file', 'extensions:woff,woff2,ttf,otf', 'max:8192'],
            'footer_brand' => ['nullable', 'string', 'max:60'],
            'footer_about' => ['nullable', 'string', 'max:300'],
            ...collect(SocialLinks::PLATFORMS)->mapWithKeys(fn ($m, $platform) => [
                SocialLinks::key($platform) => ['nullable', 'string', 'max:200', 'regex:'.SocialLinks::WEB_LINK],
            ])->all(),
            'footer_copyright' => ['nullable', 'string', 'max:200'],
            'footer_show_trust' => ['nullable', 'boolean'],
            'footer_category_ids' => ['nullable', 'array'],
            'footer_category_ids.*' => ['integer'],
            'homepage_template' => ['required', 'string', 'in:'.implode(',', array_keys(config('theme.homepage_templates')))],
            'announcement_enabled' => ['nullable', 'boolean'],
            'announcement_bg' => ['nullable', 'string', 'max:9'],
            'announcement_color' => ['nullable', 'string', 'max:9'],
            'announcement_messages' => ['nullable', 'string'],
            'announcement_link' => ['nullable', 'string', 'max:255'],
            'announcement_speed' => ['nullable', 'integer', 'min:2', 'max:30'],
            'announcement_style' => ['nullable', 'in:gradient,colour'],
            'announcement_button' => ['nullable', 'string', 'max:24'],
            'storefront_font' => ['nullable', 'in:modern,classic'],
            'trust_on_product' => ['nullable', 'boolean'],
            'trust_quality' => ['nullable', 'string', 'max:60'],
            'trust_returns' => ['nullable', 'string', 'max:60'],
            'trust_cod' => ['nullable', 'string', 'max:60'],
            // Pinned message (owner, 2026-09-19) — App\Support\PinnedMessage.
            // The link is a page on this shop ("/shop") or a full web address;
            // anything else (a javascript: URL) is refused.
            'pinned_enabled' => ['nullable', 'boolean'],
            'pinned_text' => ['nullable', 'string', 'max:200', 'required_if_accepted:pinned_enabled'],
            'pinned_link' => ['nullable', 'string', 'max:255', 'regex:/^(\/(?!\/)|https?:\/\/)/i'],
            'pinned_link_label' => ['nullable', 'string', 'max:40'],
            'pinned_bg' => ['nullable', 'string', 'regex:/^#[0-9a-f]{6}$/i'],
            'pinned_color' => ['nullable', 'string', 'regex:/^#[0-9a-f]{6}$/i'],
            'pinned_until' => ['nullable', 'date'],
            'pinned_dismissible' => ['nullable', 'boolean'],
            'whatsapp_number' => ['nullable', 'string', 'max:20'],
            'whatsapp_catalog' => ['nullable', 'boolean'],
            'free_shipping_bar' => ['nullable', 'boolean'],
            'show_recently_viewed' => ['nullable', 'boolean'],
            'show_reviews' => ['nullable', 'boolean'],
            'urgency_low_stock' => ['nullable', 'boolean'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:1', 'max:100'],
            // Delivery windows. These shipped as config defaults with no field
            // anywhere, so the store owner could not change them at all.
            'show_delivery_estimate' => ['nullable', 'boolean'],
            'delivery_days_min' => ['nullable', 'integer', 'min:0', 'max:60'],
            'delivery_days_max' => ['nullable', 'integer', 'min:0', 'max:60'],
            'delivery_days_inside_min' => ['nullable', 'integer', 'min:0', 'max:60'],
            'delivery_days_inside_max' => ['nullable', 'integer', 'min:0', 'max:60'],
            'sticky_buy_bar' => ['nullable', 'boolean'],
            'mascot_girl' => ['nullable', 'boolean'],
            'mascot_runner' => ['nullable', 'boolean'],
            'mascot_party' => ['nullable', 'boolean'],
            'mascot_gift' => ['nullable', 'boolean'],
            'mascot_gift_amount' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'mascot_gift_minutes' => ['nullable', 'numeric', 'min:0.5', 'max:60'],
            'mascot_gift_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'mascot_tip_amount' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'mascot_fine_amount' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'mascot_stack_min' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'mascot_lines' => ['nullable', 'string', 'max:6000'],
            'mascot_script' => ['nullable', 'array', 'max:'.\App\Support\MascotLines::MAX],
            'mascot_script.*.on' => ['nullable', 'string', 'in:'.implode(',', array_keys(\App\Support\MascotLines::WHERE))],
            'mascot_script.*.ref' => ['nullable', 'string', 'max:200'],
            'mascot_script.*.say' => ['nullable', 'string', 'max:160'],
            'mascot_script.*.times' => ['nullable', 'integer', 'min:1', 'max:20'],
            'mascot_talk' => ['nullable', 'boolean'],
            'mascot_talk_own' => ['nullable', 'boolean'],
            'mascot_small_talk' => ['nullable', 'boolean'],
            'mascot_best' => ['nullable', 'boolean'],
            'mascot_talk_first' => ['nullable', 'integer', 'min:1', 'max:300'],
            'mascot_talk_gap' => ['nullable', 'integer', 'min:5', 'max:900'],
            'mascot_talk_page' => ['nullable', 'integer', 'min:0', 'max:20'],
            'mascot_talk_visit' => ['nullable', 'integer', 'min:0', 'max:200'],
            'mascot_picks' => ['nullable', 'array', 'max:'.\App\Support\MascotPicks::MAX],
            'mascot_picks.*' => ['integer'],
            'mascot_pick_seconds' => ['nullable', 'integer', 'min:15', 'max:600'],
            'mascot_size' => ['nullable', 'integer', 'min:50', 'max:200'],
            'mascot_delivery' => ['nullable', 'boolean'],
            'mascot_delivery_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'mascot_tour' => ['nullable', 'boolean'],
            'mascot_tour_seconds' => ['nullable', 'integer', 'min:8', 'max:600'],
            'mascot_tour_url' => ['nullable', 'string', 'max:255', 'regex:/^\/(?!\/)/'],
            'gift_enabled' => ['nullable', 'boolean'],
            'gift_title' => ['nullable', 'string', 'max:80'],
            'gift_note' => ['nullable', 'string', 'max:300'],
            'gift_message_label' => ['nullable', 'string', 'max:80'],
            'gift_message_placeholder' => ['nullable', 'string', 'max:200'],
            'gift_message_help' => ['nullable', 'string', 'max:200'],
            'gift_message_max' => ['nullable', 'integer', 'min:20', 'max:240'],
            'exit_intent' => ['nullable', 'boolean'],
            'logo' => ['nullable', 'image', 'max:2048'],
            'logo_mobile' => ['nullable', 'image', 'max:2048'],
            'logo_align' => ['nullable', 'in:left,center,right'],
            'header_center_image' => ['nullable', 'image', 'max:2048'],
            'header_center_link' => ['nullable', 'string', 'max:255'],
            'favicon' => ['nullable', 'image', 'max:512'],
            'logo_height_desktop' => ['nullable', 'integer', 'min:16', 'max:120'],
            'logo_height_mobile' => ['nullable', 'integer', 'min:16', 'max:100'],
            'header_center_height' => ['nullable', 'integer', 'min:16', 'max:100'],
            'cbar_enabled' => ['nullable', 'boolean'],
            'cbar_text' => ['nullable', 'string', 'max:200'],
            'cbar_code' => ['nullable', 'string', 'max:40'],
            'cbar_link' => ['nullable', 'string', 'max:255'],
            'cbar_link_label' => ['nullable', 'string', 'max:40'],
            'cbar_bg' => ['nullable', 'string', 'max:9'],
            'cbar_color' => ['nullable', 'string', 'max:9'],
            'menu_icon' => ['nullable', 'image', 'max:1024'],
            'menu_icon_rotation' => ['nullable', 'integer', 'min:0', 'max:360'],
            'menu_icon_height' => ['nullable', 'integer', 'min:16', 'max:80'],
            // Editable trust strip
            'trust_badges' => ['nullable', 'array'],
            // Product page "why buy" list (store-wide; categories/products can override)
            'pdp_points_heading' => ['nullable', 'string', 'max:80'],
            'pdp_points' => ['nullable', 'array', 'max:'.\App\Support\Storefront\PdpPoints::MAX],
            'pdp_points.*.icon' => ['nullable', 'string', 'max:24'],
            'pdp_points.*.title' => ['nullable', 'string', 'max:80'],
            'pdp_points.*.text' => ['nullable', 'string', 'max:140'],
            // Product page "Care instructions" fold; blank hides it
            'pdp_care_text' => ['nullable', 'string', 'max:2000'],
            'trust_badges.*.icon' => ['nullable', 'string', 'max:24'],
            'trust_badges.*.title' => ['nullable', 'string', 'max:40'],
            'trust_badges.*.text' => ['nullable', 'string', 'max:60'],
            // Editable homepage content
            'home' => ['nullable', 'array'],
            'home.*' => ['nullable', 'string', 'max:500'],
            'hero_image' => ['nullable', 'image', 'max:4096'],
            'promise_image' => ['nullable', 'image', 'max:4096'],
            'spotlight_image' => ['nullable', 'image', 'max:4096'],
            'occasions_image' => ['nullable', 'image', 'max:4096'],
            'spotlight_video' => ['nullable', 'file', 'mimes:mp4,webm,mov,m4v', 'max:51200'],
            'spotlight_stats' => ['nullable', 'array', 'max:8'],
            'spotlight_stats.*.value' => ['nullable', 'string', 'max:16'],
            'spotlight_stats.*.label' => ['nullable', 'string', 'max:40'],

            // Storefront homepage builder
            'feature_strip' => ['nullable', 'array'],
            'feature_strip.*.icon' => ['nullable', 'string', 'max:24'],
            'feature_strip.*.title' => ['nullable', 'string', 'max:60'],
            'highlight_category_ids' => ['nullable', 'array'],
            'highlight_category_ids.*' => ['integer'],
            'category_scroller_ids' => ['nullable', 'array'],
            'category_scroller_ids.*' => ['integer'],
            'hero_slides' => ['nullable', 'array'],
            'hero_slides.*.alt' => ['nullable', 'string', 'max:140'],
            'hero_slides.*.seconds' => ['nullable', 'numeric', 'min:2', 'max:120'],
            'hero_slides.*.video' => ['nullable', 'string', 'max:500'],

            // Homepage builder (2026-10-24)
            'section_order' => ['nullable', 'array', 'max:80'],
            'section_order.*' => ['nullable', 'string', 'max:60'],
            'home_blocks' => ['nullable', 'array', 'max:40'],
            'home_blocks.*' => ['nullable', 'string', 'max:200000'],
            'hero_trust' => ['nullable', 'array', 'max:3'],
            'hero_trust.*' => ['nullable', 'string', 'max:60'],
            'gift_promises' => ['nullable', 'array', 'max:3'],
            'gift_promises.*.icon' => ['nullable', 'string', 'max:24'],
            'gift_promises.*.title' => ['nullable', 'string', 'max:60'],
            'gift_promises.*.text' => ['nullable', 'string', 'max:80'],
            'gifting_steps' => ['nullable', 'array', 'max:4'],
            'gifting_steps.*.title' => ['nullable', 'string', 'max:60'],
            'gifting_steps.*.text' => ['nullable', 'string', 'max:120'],
            'home_products' => ['nullable', 'array'],
            'home_products.*' => ['nullable', 'array', 'max:24'],
            'home_products.*.*' => ['integer'],
            'reviews_ids' => ['nullable', 'array', 'max:24'],
            'reviews_ids.*' => ['integer'],
            'featured_lead_image' => ['nullable', 'image', 'max:4096'],
            'hero_slide_images' => ['nullable', 'array'],
            'hero_slide_images.*' => ['nullable', 'image', 'max:4096'],
            'hero_slide_urls' => ['nullable', 'array'],
            'hero_slide_urls.*' => ['nullable', 'string', 'max:500'],
            'hero_slide_videos' => ['nullable', 'array'],
            'hero_slide_videos.*' => ['nullable', 'file', 'mimes:mp4,webm,mov,m4v,ogg', 'max:51200'],
            'hero_slide_video_urls' => ['nullable', 'array'],
            'hero_slide_video_urls.*' => ['nullable', 'string', 'max:500'],

            // "Shop by occasion" tiles (Meridian template)
            'occasions' => ['nullable', 'array', 'max:12'],
            'occasions.*.label' => ['nullable', 'string', 'max:40'],
            'occasions.*.tagline' => ['nullable', 'string', 'max:80'],
            'occasions.*.link' => ['nullable', 'string', 'max:255'],

            // Section builder
            'home_sections_json' => ['nullable', 'string'],
            'block_image' => ['nullable', 'array'],
            'block_image.*.*' => ['nullable', 'image', 'max:4096'],
            'block_banner' => ['nullable', 'array'],
            'block_banner.*' => ['nullable', 'image', 'max:4096'],
            'block_cta' => ['nullable', 'array'],
            'block_cta.*' => ['nullable', 'image', 'max:4096'],

            // Floating contact buttons
            'messenger_url' => ['nullable', 'string', 'max:255'],

            // Discover page tiles
            'discover_tiles_json' => ['nullable', 'string'],
            'discover_image' => ['nullable', 'array'],
            'discover_image.*' => ['nullable', 'image', 'max:2048'],

            // Printed thank-you cards
            'card_w' => ['nullable', 'integer', 'min:30', 'max:150'],
            'card_h' => ['nullable', 'integer', 'min:30', 'max:200'],
            'card_font' => ['nullable', 'string', 'max:20'],
            'card_font_custom' => ['nullable', 'string', 'max:120'],
            'card_font_scale' => ['nullable', 'integer', 'min:50', 'max:200'],
            'card_line_height' => ['nullable', 'integer', 'min:100', 'max:250'],
            'card_letter_spacing' => ['nullable', 'integer', 'min:-10', 'max:50'],
            'card_gap' => ['nullable', 'numeric', 'min:0', 'max:20'],
            'card_padding' => ['nullable', 'numeric', 'min:0', 'max:25'],
            'card_align' => ['nullable', 'in:left,center,right'],
            'card_valign' => ['nullable', 'in:top,center,bottom'],
            'card_text_color' => ['nullable', 'string', 'max:9'],
            'card_bg' => ['nullable', 'string', 'max:9'],
            'card_border' => ['nullable', 'in:none,dashed,dotted,solid,double'],
            'card_border_color' => ['nullable', 'string', 'max:9'],
            'card_border_width' => ['nullable', 'integer', 'min:1', 'max:6'],
            'card_border_inset' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'card_logo_height' => ['nullable', 'integer', 'min:5', 'max:60'],
            'card_uppercase' => ['nullable', 'boolean'],
            'card_show_logo' => ['nullable', 'boolean'],

            // Catalog
            'products_per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
            'default_sort' => ['nullable', 'in:new,popular,best_selling,price_asc,price_desc,name'],

            // Storefront filters
            'filter_attributes' => ['nullable', 'array'],
            'filter_custom_fields' => ['nullable', 'array'],
            'filter_categories' => ['nullable', 'array'],
            'filter_categories.*' => ['integer'],
            'filter_price_ranges' => ['nullable', 'string'],
        ], [
            'pinned_text.required_if_accepted' => 'Write the pinned message before switching it on.',
            'pinned_link.regex' => 'The pinned message link must be a page on the shop (starting with /) or a full web address (https://…).',
            'pinned_bg.regex' => 'Pick the pinned message background with the colour picker.',
            'pinned_color.regex' => 'Pick the pinned message text colour with the colour picker.',
            ...collect(SocialLinks::PLATFORMS)->mapWithKeys(fn ($m, $platform) => [
                SocialLinks::key($platform).'.regex' => "The {$m['label']} link must be a web address, like {$m['placeholder']}",
            ])->all(),
        ]);

        $current = theme();

        // Files (images) — upload replaces, or "remove" checkbox clears.
        // Branding art is downscaled + converted to small WebP so pages load fast
        // (important for ad traffic). Caps are ~2× the largest display size.
        // Higher caps + quality for the logo so it stays crisp on hi-dpi screens.
        $brandingMax = ['logo' => 1200, 'logo_mobile' => 800, 'header_center_image' => 800, 'menu_icon' => 200, 'favicon' => 128];
        foreach (['logo', 'logo_mobile', 'header_center_image', 'menu_icon', 'favicon'] as $file) {
            $urlPick = trim((string) $request->input($file.'_url', ''));
            if ($request->hasFile($file)) {
                if (! empty($current[$file]) && ! str_starts_with($current[$file], 'http')) {
                    $this->letGo[] = $current[$file];
                }
                $current[$file] = $optimizer->storeWebp($request->file($file), 'branding', $brandingMax[$file], 92);
            } elseif ($urlPick !== '') {
                // Media-library pick (reused in place) or a remote URL (imported).
                $path = public_url_to_path($urlPick) ?: $optimizer->storeWebpFromUrl($urlPick, 'branding', $brandingMax[$file], 92);
                if (! empty($current[$file]) && $current[$file] !== $path && ! str_starts_with($current[$file], 'http')) {
                    $this->letGo[] = $current[$file];
                }
                $current[$file] = $path;
            } elseif ($request->boolean('remove_'.$file) || $request->boolean($file.'_cleared')) {
                if (! empty($current[$file]) && ! str_starts_with($current[$file], 'http')) {
                    $this->letGo[] = $current[$file];
                }
                $current[$file] = null;
            }
        }

        // Custom font uploads (Blore etc.) → stored on public disk.
        foreach (['font_heading_file', 'font_body_file'] as $fontFile) {
            if ($request->hasFile($fontFile)) {
                if (! empty($current[$fontFile])) {
                    Storage::disk('public')->delete($current[$fontFile]);
                }
                // storeAs (not store) so the file keeps its extension: the
                // caching rules in public/.htaccess and Cloudflare's edge cache
                // are both extension-driven.
                $upload = $request->file($fontFile);
                $current[$fontFile] = $upload->storeAs(
                    'fonts',
                    \Illuminate\Support\Str::random(40).'.'.strtolower($upload->getClientOriginalExtension()),
                    'public',
                );
            }
        }

        $home = $this->buildHomeContent($request, $optimizer, $data);
        Setting::put('home_content', $home);

        // Booleans (checkboxes)
        foreach (['whatsapp_catalog', 'announcement_enabled', 'pinned_enabled', 'pinned_dismissible', 'free_shipping_bar', 'show_recently_viewed', 'show_reviews', 'show_frequently_bought', 'urgency_low_stock', 'show_delivery_estimate', 'sticky_buy_bar', 'mascot_girl', 'mascot_runner', 'mascot_party', 'mascot_gift', 'mascot_delivery', 'mascot_tour', 'exit_intent', 'show_call_button', 'show_whatsapp_button', 'show_messenger_button', 'show_share_button', 'show_purchase_pop', 'cbar_enabled', 'footer_show_trust', 'trust_on_product', 'card_uppercase', 'card_show_logo', 'gift_enabled'] as $bool) {
            $current[$bool] = $request->boolean($bool);
        }

        // Trust strip badges: keep only rows with a title.
        if (array_key_exists('trust_badges', $data)) {
            $current['trust_badges'] = collect($data['trust_badges'] ?? [])
                ->map(fn ($b) => [
                    'icon' => trim((string) ($b['icon'] ?? '')),
                    'title' => trim((string) ($b['title'] ?? '')),
                    'text' => trim((string) ($b['text'] ?? '')),
                ])
                ->filter(fn ($b) => $b['title'] !== '')
                ->values()->all();
        }

        // Product page points. The editor always posts its heading field, so
        // its presence says the card was on the page — an empty list then
        // means "show nothing", not "field missing".
        if ($request->has('pdp_points_heading')) {
            $current['pdp_points_heading'] = trim((string) $request->input('pdp_points_heading'));
            $current['pdp_points'] = \App\Support\Storefront\PdpPoints::clean($data['pdp_points'] ?? []);
        }

        // Announcement messages: one per line -> array
        if (array_key_exists('announcement_messages', $data)) {
            $current['announcement_messages'] = collect(preg_split('/\r\n|\r|\n/', (string) $data['announcement_messages']))
                ->map(fn ($l) => trim($l))->filter()->values()->all();
            unset($data['announcement_messages']);
        }

        // Scalars
        foreach (['primary', 'accent', 'background', 'text', 'button_from', 'button_to', 'button_ink', 'button_style', 'product_first_tab', 'card_photo_seconds', 'font_heading', 'font_heading_src', 'font_body', 'font_body_src', 'homepage_template', 'announcement_bg', 'announcement_color', 'announcement_link', 'announcement_speed', 'announcement_style', 'announcement_button', 'storefront_font', 'trust_quality', 'trust_returns', 'trust_cod', 'pinned_text', 'pinned_link', 'pinned_link_label', 'pinned_bg', 'pinned_color', 'pinned_until', 'whatsapp_number', 'messenger_url', 'low_stock_threshold', 'mascot_gift_amount', 'mascot_gift_minutes', 'mascot_gift_hours', 'mascot_size', 'mascot_tour_seconds', 'mascot_delivery_days', 'mascot_tip_amount', 'mascot_fine_amount', 'mascot_stack_min', 'mascot_lines', 'mascot_pick_seconds', 'mascot_tour_url', 'mascot_talk_first', 'mascot_talk_gap', 'mascot_talk_page', 'mascot_talk_visit', 'delivery_days_min', 'delivery_days_max', 'delivery_days_inside_min', 'delivery_days_inside_max', 'pdp_care_text', 'logo_align', 'logo_height_desktop', 'logo_height_mobile', 'header_center_height', 'header_center_link', 'menu_icon_rotation', 'menu_icon_height', 'products_per_page', 'default_sort', 'cbar_text', 'cbar_code', 'cbar_link', 'cbar_link_label', 'cbar_bg', 'cbar_color', 'footer_brand', 'footer_about', 'footer_copyright',
            'card_w', 'card_h', 'card_font', 'card_font_custom', 'card_font_scale', 'card_line_height',
            'card_letter_spacing', 'card_gap', 'card_padding', 'card_align', 'card_valign',
            'card_text_color', 'card_bg', 'card_border', 'card_border_color', 'card_border_width',
            'card_border_inset', 'card_logo_height'] as $key) {
            if (array_key_exists($key, $data)) {
                $current[$key] = $data[$key];
            }
        }

        // What she says and how much: the form says the editor was on it, so
        // an emptied list and an un-ticked switch are both saved as such.
        // The rows take over from the first version's text box.
        if ($request->has('mascot_script_present')) {
            $current['mascot_script'] = \App\Support\MascotLines::clean((array) $request->input('mascot_script', []));
            $current['mascot_lines'] = '';
            foreach (['mascot_talk', 'mascot_talk_own', 'mascot_small_talk', 'mascot_best'] as $switch) {
                $current[$switch] = $request->boolean($switch);
            }
        }

        // Her picks: the form always says whether the list was on it, so
        // un-ticking every piece empties the list.
        if ($request->has('mascot_picks_present')) {
            $current['mascot_picks'] = collect((array) $request->input('mascot_picks', []))
                ->map(fn ($id) => (int) $id)->filter()->unique()->take(\App\Support\MascotPicks::MAX)->values()->all();
        }

        // Social accounts, already turned into full addresses above.
        foreach (array_keys(SocialLinks::PLATFORMS) as $platform) {
            if (array_key_exists($key = SocialLinks::key($platform), $data)) {
                $current[$key] = $data[$key];
            }
        }

        // Footer "Shop" categories (ordered). The _present marker lets an empty
        // selection clear the list (fall back to auto) rather than being ignored.
        if ($request->has('footer_category_ids_present')) {
            $current['footer_category_ids'] = collect($request->input('footer_category_ids', []))
                ->map(fn ($i) => (int) $i)->filter()->values()->all();
        }

        Setting::put('theme', $current);

        // ---- Storefront filters ----
        $sf = Setting::get('storefront_filters', []);
        $sf = is_array($sf) ? $sf : [];
        $sf['attributes'] = array_values(array_filter((array) $request->input('filter_attributes', [])));
        $sf['custom_fields'] = array_values(array_filter((array) $request->input('filter_custom_fields', [])));
        // Which categories appear as a filter option in the sidebar (admin choice).
        $sf['categories'] = array_values(array_filter(array_map('intval', (array) $request->input('filter_categories', []))));
        $sf['category'] = $request->boolean('filter_category');
        $sf['colors'] = $request->boolean('filter_colors');
        $sf['tags'] = $request->boolean('filter_tags');
        $sf['price'] = $request->boolean('filter_price');
        $sf['in_stock'] = $request->boolean('filter_in_stock');
        $sf['on_sale'] = $request->boolean('filter_on_sale');
        $ranges = collect(preg_split('/\r\n|\r|\n/', (string) $request->input('filter_price_ranges', '')))
            ->map(fn ($l) => array_map('trim', explode('-', $l)))
            ->filter(fn ($r) => count($r) === 2 && is_numeric($r[0]) && is_numeric($r[1]))
            ->map(fn ($r) => [(float) $r[0], (float) $r[1]])->values()->all();
        if ($ranges) {
            $sf['price_ranges'] = $ranges;
        }
        Setting::put('storefront_filters', $sf);

        // ---- Per-page filter overrides (global default + per-page overrides) ----
        // The Appearance UI submits a JSON map { "<pageKey>": { enabled, ...cfg } }.
        // Only enabled pages are kept; everything else inherits the global default.
        $overrides = json_decode((string) $request->input('filter_overrides_json', ''), true);
        if (is_array($overrides)) {
            $clean = [];
            foreach ($overrides as $pageKey => $ov) {
                if (! is_array($ov) || empty($ov['enabled'])) {
                    continue;
                }
                $clean[$pageKey] = [
                    'enabled' => true,
                    'categories' => array_values(array_filter(array_map('intval', (array) ($ov['categories'] ?? [])))),
                    'attributes' => array_values(array_filter((array) ($ov['attributes'] ?? []))),
                    'custom_fields' => array_values(array_filter((array) ($ov['custom_fields'] ?? []))),
                    'category' => ! empty($ov['category']),
                    'colors' => ! empty($ov['colors']),
                    'tags' => ! empty($ov['tags']),
                    'price' => ! empty($ov['price']),
                    'in_stock' => ! empty($ov['in_stock']),
                    'on_sale' => ! empty($ov['on_sale']),
                ];
            }
            Setting::put('storefront_filter_overrides', $clean);
        }

        // ---- Discover page tiles (image + name + link) ----
        $tiles = json_decode((string) $request->input('discover_tiles_json', ''), true);
        if (is_array($tiles)) {
            foreach ((array) $request->file('discover_image', []) as $i => $file) {
                if ($file && $file->isValid()) {
                    $tiles[$i]['image'] = $optimizer->storeWebp($file, 'discover', 800, 85);
                }
            }
            $tiles = collect($tiles)
                ->map(fn ($t) => [
                    'image' => trim((string) ($t['image'] ?? '')),
                    'name' => trim((string) ($t['name'] ?? '')),
                    'link' => trim((string) ($t['link'] ?? '')),
                ])
                ->filter(fn ($t) => $t['image'] !== '')
                ->values()->all();
            Setting::put('discover_tiles', $tiles);
        }

        // Homepage content/sections may have changed — rebuild its cache.
        Cache::forget(HomeController::CACHE_KEY);

        // Everything is saved, so what no longer has a place can go. A picture
        // that came from the library may still be a category's or a product's.
        foreach (array_unique($this->letGo) as $path) {
            MediaUsage::deleteIfUnused($path);
        }

        return back()->with('success', 'Appearance updated.');
    }

    /**
     * The homepage builder's live preview: the form as it stands, unsaved.
     * The draft is kept for half an hour under a random token that only this
     * admin can open (HomeController), and nothing is written to the store.
     */
    public function preview(Request $request, ImageOptimizer $optimizer)
    {
        $data = $request->validate([
            'home' => ['nullable', 'array'],
            'home.*' => ['nullable', 'string', 'max:500'],
        ]);

        $token = \Illuminate\Support\Str::random(40);
        Cache::put(HomeController::PREVIEW_KEY.$token, [
            'user' => auth('web')->id(),
            'home' => $this->buildHomeContent($request, $optimizer, $data, true),
            // The design picked in the form, so switching designs previews too.
            'template' => is_string($t = $request->input('homepage_template')) && config('theme.homepage_templates.'.$t) ? $t : null,
        ], now()->addMinutes(30));

        return response()->json(['url' => route('home', ['home_preview' => $token])]);
    }

    /**
     * The homepage settings this request describes, on top of what is saved.
     *
     * Shared by update() and preview(). A dry run (the builder's live
     * preview) stores nothing, deletes nothing and downloads nothing: a
     * library pick is used where it is, a remote picture is shown from its own
     * address, and device uploads only arrive with a real save.
     */
    protected function buildHomeContent(Request $request, ImageOptimizer $optimizer, array $data, bool $dryRun = false): array
    {
        $delete = function (?string $path) use ($dryRun) {
            if (! $dryRun && filled($path)) {
                $this->letGo[] = $path;
            }
        };
        $fetch = fn (string $url, ...$args) => $dryRun ? $url : $optimizer->storeWebpFromUrl($url, ...$args);
        $pick = function (string $field) use ($request) {
            $url = trim((string) $request->input($field.'_url', ''));

            return $url === '' ? null : (public_url_to_path($url) ?: $url);
        };

        // ---- Editable homepage content (stored separately under 'home_content') ----
        $home = Setting::get('home_content', []);
        $home = is_array($home) ? $home : [];
        foreach (($data['home'] ?? []) as $key => $value) {
            if (array_key_exists($key, config('home.defaults', []))) {
                $home[$key] = is_string($value) ? trim($value) : $value;
            }
        }
        $heroPick = trim((string) $request->input('hero_image_url', ''));
        if ($request->hasFile('hero_image')) {
            if (! empty($home['hero_image']) && ! str_starts_with($home['hero_image'], 'http')) {
                $delete($home['hero_image']);
            }
            $home['hero_image'] = $optimizer->storeWebp($request->file('hero_image'), 'branding', 1600, 85);
        } elseif ($heroPick !== '') {
            $path = public_url_to_path($heroPick) ?: $fetch($heroPick, 'branding', 1600, 85);
            if (! empty($home['hero_image']) && $home['hero_image'] !== $path && ! str_starts_with($home['hero_image'], 'http')) {
                $delete($home['hero_image']);
            }
            $home['hero_image'] = $path;
        } elseif (($request->boolean('remove_hero_image') || $request->boolean('hero_image_cleared')) && ! empty($home['hero_image'])) {
            if (! str_starts_with($home['hero_image'], 'http')) {
                $delete($home['hero_image']);
            }
            $home['hero_image'] = null;
        }

        // "Our promise" band image (same upload/library/clear flow as the hero).
        $promisePick = trim((string) $request->input('promise_image_url', ''));
        if ($request->hasFile('promise_image')) {
            if (! empty($home['promise_image']) && ! str_starts_with($home['promise_image'], 'http')) {
                $delete($home['promise_image']);
            }
            $home['promise_image'] = $optimizer->storeWebp($request->file('promise_image'), 'branding', 1400, 85);
        } elseif ($promisePick !== '') {
            $path = public_url_to_path($promisePick) ?: $fetch($promisePick, 'branding', 1400, 85);
            if (! empty($home['promise_image']) && $home['promise_image'] !== $path && ! str_starts_with($home['promise_image'], 'http')) {
                $delete($home['promise_image']);
            }
            $home['promise_image'] = $path;
        } elseif ($request->boolean('promise_image_cleared') && ! empty($home['promise_image'])) {
            if (! str_starts_with($home['promise_image'], 'http')) {
                $delete($home['promise_image']);
            }
            $home['promise_image'] = null;
        }

        // Featured section's custom large tile (same upload/library/clear flow).
        $leadPick = trim((string) $request->input('featured_lead_image_url', ''));
        if ($request->hasFile('featured_lead_image')) {
            $home['featured_lead_image'] = $optimizer->storeWebp($request->file('featured_lead_image'), 'branding', 1400, 85);
        } elseif ($leadPick !== '') {
            $home['featured_lead_image'] = public_url_to_path($leadPick) ?: $fetch($leadPick, 'branding', 1400, 85);
        } elseif ($request->boolean('featured_lead_image_cleared')) {
            $home['featured_lead_image'] = null;
        }

        // Only known choices for the builder's pick-one settings.
        foreach (['featured', 'best', 'new', 'spotlight'] as $p) {
            if (! in_array($home[$p.'_source'] ?? 'auto', ['auto', 'products', 'collection', 'category'], true)) {
                $home[$p.'_source'] = 'auto';
            }
        }
        // The hero band: product cards or the picture slides; at most 15 cards.
        if (! in_array($home['hero_mode'] ?? 'products', ['products', 'slides'], true)) {
            $home['hero_mode'] = 'products';
        }
        if (! in_array($home['hero_source'] ?? 'auto', ['auto', 'tag', 'category', 'collection', 'products'], true)) {
            $home['hero_source'] = 'auto';
        }
        if (filled($home['hero_limit'] ?? null)) {
            $home['hero_limit'] = (string) max(1, min(\App\Http\Controllers\Shop\HomeController::HERO_MAX, (int) $home['hero_limit']));
        }
        if (! in_array($home['featured_lead_mode'] ?? 'first', ['first', 'product', 'custom', 'none'], true)) {
            $home['featured_lead_mode'] = 'first';
        }

        // Builder lists: the hero's trust points, the gift promises, the gifting
        // steps, hand-picked products and reviews. Each list's _present marker
        // lets an emptied list save as empty instead of being ignored.
        if ($request->has('hero_trust_present')) {
            $home['hero_trust'] = collect($request->input('hero_trust', []))
                ->map(fn ($t) => trim((string) $t))->filter()->take(3)->values()->all();
        }
        if ($request->has('gift_promises_present')) {
            $home['gift_promises'] = collect($request->input('gift_promises', []))
                ->map(fn ($r) => ['icon' => trim((string) ($r['icon'] ?? '')), 'title' => trim((string) ($r['title'] ?? '')), 'text' => trim((string) ($r['text'] ?? ''))])
                ->filter(fn ($r) => $r['title'] !== '')->take(3)->values()->all();
        }
        if ($request->has('gifting_steps_present')) {
            $home['gifting_steps'] = collect($request->input('gifting_steps', []))
                ->map(fn ($r) => ['title' => trim((string) ($r['title'] ?? '')), 'text' => trim((string) ($r['text'] ?? ''))])
                ->filter(fn ($r) => $r['title'] !== '')->take(4)->values()->all();
        }
        foreach (array_keys((array) $request->input('home_products_present', [])) as $p) {
            if (in_array($p, ['featured', 'best', 'new', 'spotlight', 'hero'], true)) {
                $home[$p.'_product_ids'] = collect($request->input('home_products.'.$p, []))
                    ->map(fn ($id) => (int) $id)->filter()->unique()
                    ->take($p === 'hero' ? \App\Http\Controllers\Shop\HomeController::HERO_MAX : 24)->values()->all();
            }
        }
        // Collection spotlight: its figures, its poster picture and its video.
        if ($request->has('spotlight_stats_present')) {
            $home['spotlight_stats'] = collect($request->input('spotlight_stats', []))
                ->map(fn ($r) => ['value' => trim((string) ($r['value'] ?? '')), 'label' => trim((string) ($r['label'] ?? ''))])
                ->filter(fn ($r) => $r['value'] !== '')->take(4)->values()->all();
        }
        $spotPick = trim((string) $request->input('spotlight_image_url', ''));
        if ($request->hasFile('spotlight_image')) {
            if (! empty($home['spotlight_image']) && ! str_starts_with($home['spotlight_image'], 'http')) {
                $delete($home['spotlight_image']);
            }
            $home['spotlight_image'] = $dryRun ? null : $optimizer->storeWebp($request->file('spotlight_image'), 'branding', 1600, 85);
        } elseif ($spotPick !== '') {
            $home['spotlight_image'] = public_url_to_path($spotPick) ?: $fetch($spotPick, 'branding', 1600, 85);
        } elseif ($request->boolean('spotlight_image_cleared')) {
            $home['spotlight_image'] = null;
        }
        // The Signature design's gift-guide photo (same upload/library/clear flow).
        $occPick = trim((string) $request->input('occasions_image_url', ''));
        if ($request->hasFile('occasions_image')) {
            if (! empty($home['occasions_image']) && ! str_starts_with($home['occasions_image'], 'http')) {
                $delete($home['occasions_image']);
            }
            $home['occasions_image'] = $dryRun ? null : $optimizer->storeWebp($request->file('occasions_image'), 'branding', 1600, 85);
        } elseif ($occPick !== '') {
            $home['occasions_image'] = public_url_to_path($occPick) ?: $fetch($occPick, 'branding', 1600, 85);
        } elseif ($request->boolean('occasions_image_cleared')) {
            $home['occasions_image'] = null;
        }
        // The video field works like the picture field: a file from the
        // device, a pick from the media library (or a pasted link), or Remove.
        // A replaced video stays in the library — it may be picked again.
        $videoPick = trim((string) $request->input('spotlight_video_url', ''));
        if ($request->hasFile('spotlight_video')) {
            if (! $dryRun) {
                $home['spotlight_video'] = $request->file('spotlight_video')->store('hero-videos', 'public');
            }
        } elseif ($videoPick !== '') {
            $home['spotlight_video'] = public_url_to_path($videoPick) ?: $videoPick;
        } elseif ($request->boolean('spotlight_video_cleared')) {
            $home['spotlight_video'] = null;
        }

        if ($request->has('reviews_ids_present')) {
            $home['reviews_ids'] = collect($request->input('reviews_ids', []))
                ->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
        }

        // ---- Storefront homepage builder ----
        // Section toggles
        // Only touch a toggle the form actually submitted. The gift-finder
        // checkbox did not exist on this form for a while, so every save was
        // silently writing it false and hiding the section on the storefront.
        $toggles = collect(config('home.sections'))->pluck('toggle')
            ->merge(['show_feature_strip', 'show_categories', 'show_best_selling', 'show_new_arrivals', 'show_highlights', 'show_promise', 'show_deals', 'show_occasions', 'show_gift_finder', 'show_gifting_steps', 'show_recently_viewed', 'show_picked_for_you'])
            ->unique();
        foreach ($toggles as $t) {
            if ($request->has('home_'.$t.'_present')) {
                $home[$t] = $request->boolean('home_'.$t);
            }
        }

        // Gift-finder budget bands (min/max in taka; blank = open-ended).
        if ($request->has('gift_budgets')) {
            $home['gift_budgets'] = collect($request->input('gift_budgets', []))
                ->map(fn ($b) => [
                    'min' => filled($b['min'] ?? null) ? (float) $b['min'] : null,
                    'max' => filled($b['max'] ?? null) ? (float) $b['max'] : null,
                ])
                ->filter(fn ($b) => $b['min'] !== null || $b['max'] !== null)
                ->values()->all();
        }

        // Feature strip
        if ($request->has('feature_strip')) {
            $home['feature_strip'] = collect($request->input('feature_strip', []))
                ->map(fn ($f) => ['icon' => trim((string) ($f['icon'] ?? '')), 'title' => trim((string) ($f['title'] ?? ''))])
                ->filter(fn ($f) => $f['title'] !== '')->values()->all();
        }

        // Highlighted categories + Category scroller (ordered). The _present marker
        // lets an empty selection clear the list rather than being ignored.
        if ($request->has('highlight_category_ids_present')) {
            $home['highlight_category_ids'] = collect($request->input('highlight_category_ids', []))
                ->map(fn ($i) => (int) $i)->filter()->values()->all();
        }
        if ($request->has('category_scroller_ids_present')) {
            $home['category_scroller_ids'] = collect($request->input('category_scroller_ids', []))
                ->map(fn ($i) => (int) $i)->filter()->values()->all();
        }

        // Hero slides: edit links / remove / reorder existing, then append new
        // uploads. Rows keep their stored index as the form key (so edits land
        // on the right slide); the up/down arrows only rewrite each row's
        // "position", and a slide without one stays where it was.
        $slides = collect($home['hero_slides'] ?? []);
        $edits = $request->input('hero_slides', []);
        $slides = $slides->reject(fn ($s, $i) => ! empty($edits[$i]['remove']))
            ->map(function ($s, $i) use ($edits, $request) {
                $e = $edits[$i] ?? [];
                if (isset($e['link'])) {
                    $s['link'] = trim((string) $e['link']);
                }
                if (array_key_exists('alt', $e)) {
                    $s['alt'] = trim((string) $e['alt']);
                }
                if (array_key_exists('seconds', $e)) {
                    $seconds = (float) $e['seconds'];
                    if ($seconds > 0) {
                        $s['seconds'] = max(2, min(120, $seconds));
                    } else {
                        unset($s['seconds']);
                    }
                }
                if (! empty($e['sound_present'])) {
                    $s['sound'] = ! empty($e['sound']);
                }
                if (filled($s['video'] ?? null) && filled($e['video'] ?? null)) {
                    $s['video'] = trim((string) $e['video']);
                }
                if (filled($s['image'] ?? null) && ($new = $this->replacedSlideImage($request, $i, $s['image']))) {
                    $s['image'] = $new;
                }

                return $s;
            })
            ->sortBy(fn ($s, $i) => is_numeric($edits[$i]['position'] ?? null) ? (int) $edits[$i]['position'] : $i)
            ->values();
        if ($request->hasFile('hero_slide_images')) {
            foreach ($request->file('hero_slide_images') as $file) {
                if ($file && $file->isValid()) {
                    $slides->push(['image' => $this->storeHeroImage($file), 'link' => '']);
                }
            }
        }
        // Media-library picks → new slides (store the disk path, or keep a remote URL).
        // A video picked from the library becomes a video slide.
        foreach ((array) $request->input('hero_slide_urls', []) as $url) {
            $url = trim((string) $url);
            if ($url !== '') {
                $isVideo = (bool) preg_match('/\.(mp4|webm|mov|m4v)(\?.*)?$/i', $url);
                $slides->push([$isVideo ? 'video' : 'image' => public_url_to_path($url) ?: $url, 'link' => '']);
            }
        }
        // Video slides: an uploaded file (self-hosted) or a pasted YouTube/Vimeo
        // link. video_meta() (used at render time) normalises either shape.
        if ($request->hasFile('hero_slide_videos')) {
            foreach ($request->file('hero_slide_videos') as $file) {
                if ($file && $file->isValid()) {
                    $slides->push(['video' => $file->store('hero-videos', 'public'), 'link' => '']);
                }
            }
        }
        foreach ((array) $request->input('hero_slide_video_urls', []) as $url) {
            $url = trim((string) $url);
            if ($url !== '') {
                $slides->push(['video' => $url, 'link' => '']);
            }
        }
        // A slide needs an image or a video to be worth keeping — drop anything
        // that ended up with neither (e.g. a row left blank in the form).
        $home['hero_slides'] = $slides
            ->filter(fn ($s) => filled($s['image'] ?? null) || filled($s['video'] ?? null))
            ->values()->all();

        // Every slide gets its phone, tablet and capped full-size copies now,
        // whichever way its picture arrived (upload, media library, a product
        // photo). The page only ever serves copies that already exist, so a
        // slide without them sent every phone the original: on 21 Dec 2026
        // one 5.2 MB PNG was 85% of the homepage's weight.
        if (! $dryRun) {
            $this->ensureHeroVariants($optimizer, $home['hero_slides']);
        }

        // "Shop by occasion" tiles. Each row keeps its own image, resolved from
        // a device upload or a media-library pick via the shared media field;
        // an untouched row keeps whatever image it already had.
        if ($request->has('occasions')) {
            $existing = collect($home['occasions'] ?? config('home.defaults.occasions', []));
            $home['occasions'] = collect($request->input('occasions', []))
                ->map(function ($row, $i) use ($request, $existing, $dryRun, $pick) {
                    $image = $dryRun ? $pick('occasion_image_'.$i) : resolve_media($request, 'occasion_image_'.$i, 'occasions');

                    if ($image === null && ! $request->boolean('occasion_image_'.$i.'_cleared')) {
                        $image = $existing[$i]['image'] ?? null;   // untouched row
                    }

                    return [
                        'label' => trim((string) ($row['label'] ?? '')),
                        'tagline' => trim((string) ($row['tagline'] ?? '')),
                        'link' => trim((string) ($row['link'] ?? '')) ?: null,
                        'image' => $image,
                    ];
                })
                ->filter(fn ($o) => $o['label'] !== '')
                ->values()->all();
        }

        // Custom sections from the homepage builder: one JSON object per
        // section, keyed by its id, in page order; uploads keyed by the id.
        if ($request->has('home_blocks_present')) {
            $blocks = [];
            $images = (array) $request->file('block_image', []);
            $banners = (array) $request->file('block_banner', []);
            $ctas = (array) $request->file('block_cta', []);
            foreach ((array) $request->input('home_blocks', []) as $id => $json) {
                $b = json_decode((string) $json, true);
                $id = \App\Support\HomeLayout::cleanId($id);
                if (! is_array($b) || ! $id) {
                    continue;
                }
                $b['id'] = $id;
                foreach ((array) ($images[$id] ?? []) as $ii => $file) {
                    if ($file && $file->isValid()) {
                        $b['images'][$ii]['image'] = $file->store('sections', 'public');
                    }
                }
                if (($file = $banners[$id] ?? null) && $file->isValid()) {
                    $b['banner']['image'] = $file->store('sections', 'public');
                }
                if (($file = $ctas[$id] ?? null) && $file->isValid()) {
                    $b['cta']['image'] = $file->store('sections', 'public');
                }
                $blocks[] = $b;
            }
            $home['sections'] = $this->normalizeSections($blocks);
        }

        // The order of everything under the hero, as the builder posted it.
        // Only tokens that name a real section survive.
        if ($request->has('section_order_present')) {
            $known = collect(\App\Support\HomeLayout::builtins())
                ->merge(collect($home['sections'] ?? [])->pluck('id')->filter()->map(fn ($id) => 'block:'.$id));
            $home['section_order'] = collect($request->input('section_order', []))
                ->map(fn ($t) => (string) $t)->filter(fn ($t) => $known->contains($t))
                ->unique()->values()->all();
        }

        // Older form: the whole block list as one JSON string, by position.
        $blocks = $request->has('home_blocks_present') ? null : json_decode((string) $request->input('home_sections_json', ''), true);
        if (is_array($blocks)) {
            foreach ((array) $request->file('block_image', []) as $bi => $imgs) {
                foreach ((array) $imgs as $ii => $file) {
                    if ($file && $file->isValid()) {
                        $blocks[$bi]['images'][$ii]['image'] = $file->store('sections', 'public');
                    }
                }
            }
            foreach ((array) $request->file('block_banner', []) as $bi => $file) {
                if ($file && $file->isValid()) {
                    $blocks[$bi]['banner']['image'] = $file->store('sections', 'public');
                }
            }
            foreach ((array) $request->file('block_cta', []) as $bi => $file) {
                if ($file && $file->isValid()) {
                    $blocks[$bi]['cta']['image'] = $file->store('sections', 'public');
                }
            }
            $home['sections'] = $this->normalizeSections($blocks);
        }


        return $home;
    }

    /**
     * Store an uploaded hero picture the way product photos are stored: WebP,
     * no wider than 1920px. A camera or design-tool export kept as it came is
     * megabytes on the first screen of the shop. Anything GD would flatten or
     * cannot read (an animated GIF, an SVG) is kept as uploaded.
     */
    protected function storeHeroImage(\Illuminate\Http\UploadedFile $file): string
    {
        if (! in_array((string) $file->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return $file->store('hero', 'public');
        }

        return app(ImageOptimizer::class)->storeWebp($file, 'hero', 1920);
    }

    /**
     * The smaller copies the homepage's srcset offers for each slide picture.
     * Existing copies are found by name and left alone, and a picture already
     * narrower than a size gets no copy of it, so saving twice costs nothing.
     */
    protected function ensureHeroVariants(ImageOptimizer $optimizer, array $slides): void
    {
        foreach ($slides as $slide) {
            $path = (string) ($slide['image'] ?? '');
            if ($path === '' || str_starts_with($path, 'http')) {
                continue;
            }
            foreach (\App\Support\Storefront\HomePageData::HERO_WIDTHS as $width) {
                $optimizer->variant($path, $width);
            }
        }
    }

    /**
     * A new picture for an existing hero slide, from the slide's own media
     * field (hero_slide_image_<i>): an upload, or a library/remote pick that
     * differs from the picture it already has. Null keeps the current one.
     */
    protected function replacedSlideImage(Request $request, int|string $i, string $current): ?string
    {
        $field = 'hero_slide_image_'.$i;
        $file = $request->file($field);
        if ($file && $file->isValid() && str_starts_with((string) $file->getMimeType(), 'image/')) {
            return $this->storeHeroImage($file);
        }

        $url = trim((string) $request->input($field.'_url', ''));
        if ($url === '' || $url === $current || $url === theme_asset($current)) {
            return null;
        }
        $path = public_url_to_path($url);

        return $path === $current ? null : ($path ?: $url);
    }

    /** Sanitise builder blocks to a known shape before storing. */
    protected function normalizeSections(array $blocks): array
    {
        // 'faq' was already renderable by <x-home-block> (landing pages use it)
        // but the homepage builder never offered it — so the one section every
        // COD store needs, answering "will it tarnish / how do returns work",
        // was unreachable from Appearance.
        $types = ['banner', 'product_carousel', 'banner_carousel', 'cta_banner', 'video', 'richtext', 'reviews', 'faq'];

        return collect($blocks)->map(function ($b) use ($types) {
            $type = in_array($b['type'] ?? '', $types, true) ? $b['type'] : null;
            if (! $type) {
                return null;
            }
            $out = [
                'id' => \App\Support\HomeLayout::cleanId($b['id'] ?? null) ?? \Illuminate\Support\Str::random(8),
                'type' => $type,
                'enabled' => (bool) ($b['enabled'] ?? true),
                'title' => trim((string) ($b['title'] ?? '')),
            ];
            if ($type === 'banner') {
                $out['layout'] = in_array($b['layout'] ?? 'single', ['single', 'dual', 'grid'], true) ? $b['layout'] : 'single';
                $out['images'] = collect($b['images'] ?? [])
                    ->map(fn ($i) => ['image' => trim((string) ($i['image'] ?? '')), 'link' => trim((string) ($i['link'] ?? ''))])
                    ->filter(fn ($i) => $i['image'] !== '')->values()->all();
            }
            if (in_array($type, ['product_carousel', 'banner_carousel'], true)) {
                $out['source'] = in_array($b['source'] ?? 'new', ['new', 'best', 'featured', 'category'], true) ? $b['source'] : 'new';
                $out['category_id'] = ((int) ($b['category_id'] ?? 0)) ?: null;
                $out['limit'] = max(1, min(20, (int) ($b['limit'] ?? 10)));
                $out['view_all_link'] = trim((string) ($b['view_all_link'] ?? ''));
            }
            if ($type === 'banner_carousel') {
                $out['banner'] = [
                    'image' => trim((string) ($b['banner']['image'] ?? '')),
                    'link' => trim((string) ($b['banner']['link'] ?? '')),
                ];
            }
            if ($type === 'cta_banner') {
                $out['cta'] = [
                    'image' => trim((string) ($b['cta']['image'] ?? '')),
                    'eyebrow' => trim((string) ($b['cta']['eyebrow'] ?? '')),
                    'heading' => trim((string) ($b['cta']['heading'] ?? '')),
                    'subheading' => trim((string) ($b['cta']['subheading'] ?? '')),
                    'button_text' => trim((string) ($b['cta']['button_text'] ?? '')),
                    'button_link' => trim((string) ($b['cta']['button_link'] ?? '')),
                    'align' => in_array($b['cta']['align'] ?? 'center', ['left', 'center', 'right'], true) ? $b['cta']['align'] : 'center',
                    'height' => in_array($b['cta']['height'] ?? 'md', ['sm', 'md', 'lg'], true) ? $b['cta']['height'] : 'md',
                ];
            }
            if ($type === 'video') {
                $out['videos'] = collect($b['videos'] ?? [])
                    ->map(fn ($v) => ['title' => trim((string) ($v['title'] ?? '')), 'url' => trim((string) ($v['url'] ?? ''))])
                    ->filter(fn ($v) => $v['url'] !== '')->values()->all();
            }
            if ($type === 'faq') {
                $out['faqs'] = collect($b['faqs'] ?? [])
                    ->map(fn ($f) => ['q' => trim((string) ($f['q'] ?? '')), 'a' => trim((string) ($f['a'] ?? ''))])
                    ->filter(fn ($f) => $f['q'] !== '')->values()->all();
            }
            if ($type === 'richtext') {
                $out['html'] = (string) ($b['html'] ?? '');
            }
            if ($type === 'reviews') {
                $out['review_ids'] = collect($b['review_ids'] ?? [])
                    ->map(fn ($i) => (int) $i)->filter()->unique()->values()->all();
            }

            return $out;
        })->filter()->values()->all();
    }
}
