<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Product catalogue feeds, one per channel.
 *
 * Meta (Facebook/Instagram) — CSV. Paste the URL into Commerce Manager →
 * Catalog → Data sources → Scheduled feed. Use product_type / custom_label_N
 * to build product sets per category for ads.
 *
 * Google — RSS 2.0 XML. Paste the URL into Merchant Center → Data sources →
 * Add products from a file → scheduled fetch.
 *
 * Both walk the same products via feedProducts() — withdrawn ones included,
 * switched off — but the field formats are genuinely different and must not
 * be collapsed into one feed.
 */
class ProductFeedController extends Controller
{
    /**
     * How many `video[N].url` columns the CSV carries. Meta allows 20, but the
     * header is fixed for every row, so this stays at the handful a product
     * actually uses rather than padding 20 empty columns onto the whole feed.
     */
    private const MAX_VIDEOS = 3;

    /**
     * Every Merchant Center destination a withdrawn product is excluded from,
     * so it shows nowhere: Shopping ads, Performance Max/Display, the free
     * listings and YouTube.
     */
    private const GOOGLE_DESTINATIONS = ['Shopping_ads', 'Display_ads', 'Free_listings', 'YouTube_shopping'];

    public function meta(Request $request): StreamedResponse
    {
        // Brand follows the store's own name — never a hardcoded one, so this
        // codebase stays correct for whatever store it's deployed for.
        $brand = config('meta.defaults.brand') ?: store_name();
        $currency = config('store.currency', 'BDT');

        $columns = array_merge([
            'id', 'item_group_id', 'title', 'description', 'availability', 'status', 'condition',
            'price', 'sale_price', 'sale_price_effective_date', 'link', 'image_link', 'additional_image_link',
            'brand', 'product_type', 'custom_label_0', 'custom_label_1', 'google_product_category',
        ], array_map(fn ($i) => "video[{$i}].url", range(0, self::MAX_VIDEOS - 1)));

        $headers = [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'inline; filename="meta-catalog.csv"',
        ];

        return response()->stream(function () use ($columns, $brand, $currency) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $columns);

            $this->feedProducts()
                ->chunk(200, function ($products) use ($out, $brand, $currency) {
                    foreach ($products as $p) {
                        $images = $p->images;
                        $primary = $images->firstWhere('is_primary', true) ?? $images->first();
                        if (! $primary) {
                            continue; // Meta requires an image_link
                        }

                        // A draft, archived or deleted product goes out as an
                        // archived, out-of-stock row, never just left out.
                        $live = $this->isLive($p);

                        $cats = $p->categories->pluck('name');
                        $additional = $images->where('id', '!=', $primary->id)->take(10)
                            ->map(fn ($i) => $this->absUrl($i->url))->implode(',');
                        $videos = $this->videoColumns($p);

                        $row = fn (array $over = []) => fputcsv($out, array_values(array_replace(array_merge([
                            // id MUST equal the content_id the Pixel/CAPI sends
                            // (meta_content_id → "prod-{id}"), or Meta counts
                            // every view and purchase as unmatched and the
                            // catalogue match rate sits at 0%.
                            'id' => meta_content_id($p),
                            'item_group_id' => '',
                            'title' => $p->name,
                            'description' => feed_description($p),
                            'availability' => $live && ($p->isAvailable() || $p->isPreorder()) ? 'in stock' : 'out of stock',
                            'status' => $live ? 'active' : 'archived',
                            'condition' => 'new',
                        ], $this->metaPrices(offer_pricing()->quote($p), $currency), [
                            'link' => route('product.show', $p),
                            'image_link' => $this->absUrl($primary->url),
                            'additional_image_link' => $additional,
                            'brand' => $brand,
                            'product_type' => $cats->implode(' > '),   // your taxonomy
                            'custom_label_0' => $cats->get(0) ?? '',   // product set per category
                            'custom_label_1' => $cats->get(1) ?? '',
                            'google_product_category' => $p->googleCategory() ?? '',
                            // Videos belong to the product, so every variant row
                            // repeats the parent's clips.
                        ], $videos), $over)));

                        // Variable products: one row per variant, matching the
                        // "prod-{id}-var-{vid}" ids that Purchase events send,
                        // grouped under the parent via item_group_id.
                        if ($p->has_variants && $p->variants->isNotEmpty()) {
                            foreach ($p->variants as $v) {
                                $row([
                                    'id' => meta_content_id($p, $v),
                                    'item_group_id' => meta_content_id($p),
                                    'title' => trim($p->name.' '.$v->label),
                                    'availability' => $live && ((int) $v->stock_quantity > 0 || $p->isPreorder()) ? 'in stock' : 'out of stock',
                                    'image_link' => $this->absUrl($v->image?->url ?: $primary->url),
                                ] + $this->metaPrices(offer_pricing()->quote($p, $v), $currency));
                            }

                            continue;
                        }

                        $row();
                    }
                });

            fclose($out);
        }, 200, $headers);
    }

    /**
     * Google Shopping feed — RSS 2.0, the format Merchant Center's "Add
     * products from a file" data source fetches on a schedule.
     *
     * Deliberately not the Meta CSV renamed: Google rejects rather than ignores
     * the differences — underscored availability, a shipping block, and
     * identifier_exists for a catalogue that carries no GTINs.
     */
    public function google(Request $request): StreamedResponse
    {
        $brand = config('meta.defaults.brand') ?: store_name();
        $currency = config('store.currency', 'BDT');
        // What the checkout bills, flat charge included (DeliveryZone), not the
        // raw inside-Dhaka setting.
        $shipping = \App\Support\DeliveryZone::rate(true);

        $headers = [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Content-Disposition' => 'inline; filename="google-shopping.xml"',
        ];

        return response()->stream(function () use ($brand, $currency, $shipping) {
            $out = fopen('php://output', 'w');
            $money = fn (float $v) => number_format($v, 2, '.', '').' '.$currency;

            // One flat rate covers the whole catalogue, so render it once.
            $shippingXml = "  <g:shipping>\n  ".$this->el('g:country', 'BD')
                .'  '.$this->el('g:price', $money($shipping))."  </g:shipping>\n";

            fwrite($out, '<?xml version="1.0" encoding="UTF-8"?>'."\n"
                .'<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0">'."\n<channel>\n"
                .$this->el('title', store_name())
                .$this->el('link', rtrim(config('app.url'), '/').'/')
                .$this->el('description', store_name().' product catalogue'));

            $this->feedProducts()
                ->chunk(200, function ($products) use ($out, $brand, $money, $shippingXml) {
                    foreach ($products as $p) {
                        $images = $p->images;
                        $primary = $images->firstWhere('is_primary', true) ?? $images->first();
                        if (! $primary) {
                            continue; // Google requires an image_link
                        }

                        // Google has no "archived": a withdrawn product goes
                        // out of stock and is excluded from every surface.
                        $live = $this->isLive($p);
                        $off = $live ? [] : ['g:availability' => 'out_of_stock', 'g:excluded_destination' => self::GOOGLE_DESTINATIONS];

                        $base = [
                            // Same id the Meta feed and the Pixel/CAPI use, so
                            // one product is one string everywhere.
                            'g:id' => meta_content_id($p),
                            'g:item_group_id' => null,
                            'title' => Str::limit($p->name, 150, ''),
                            'description' => feed_description($p),
                            'link' => route('product.show', $p),
                            'g:image_link' => $this->absUrl($primary->url),
                            'g:additional_image_link' => $images->where('id', '!=', $primary->id)->take(10)
                                ->map(fn ($i) => $this->absUrl($i->url))->values()->all(),
                            'g:condition' => 'new',
                            'g:brand' => $brand,
                            'g:google_product_category' => $p->googleCategory() ?: null,
                            'g:product_type' => $p->categories->pluck('name')->implode(' > ') ?: null,
                            // Nothing here carries a manufacturer identifier —
                            // the SKU is our own code, not an MPN. Declaring
                            // that is what stops Google disapproving every item
                            // for a missing GTIN.
                            'g:identifier_exists' => 'no',
                            'g:availability' => null,
                            'g:price' => null,
                            'g:sale_price' => null,
                            'g:sale_price_effective_date' => null,
                            'g:color' => null,
                            'g:size' => null,
                            'g:material' => null,
                            'g:excluded_destination' => null,
                        ];

                        // Variable products: one item per variant, grouped under
                        // the parent so Google shows them as one product family.
                        if ($p->has_variants && $p->variants->isNotEmpty()) {
                            foreach ($p->variants as $v) {
                                $attrs = collect($v->attributes ?? []);

                                if (($v->price !== null ? (float) $v->price : (float) $p->price) <= 0) {
                                    continue; // see the guard on simple products
                                }

                                $quote = offer_pricing()->quote($p, $v);

                                $this->googleItem($out, $base, $off + [
                                    'g:id' => meta_content_id($p, $v),
                                    'g:item_group_id' => meta_content_id($p),
                                    'title' => Str::limit(trim($p->name.' '.$v->label), 150, ''),
                                    'g:image_link' => $this->absUrl($v->image?->url ?: $primary->url),
                                    'g:availability' => ((int) $v->stock_quantity > 0 || $p->isPreorder()) ? 'in_stock' : 'out_of_stock',
                                    // Regular price, and what it sells for while
                                    // an offer is on (App\Support\OfferPricing).
                                    'g:price' => $money($quote['was'] ?? $quote['price']),
                                    'g:sale_price' => $quote['was'] !== null ? $money($quote['price']) : null,
                                    'g:sale_price_effective_date' => self::saleWindow($quote['offer']),
                                    'g:color' => $this->variantAttr($attrs, ['color', 'colour']),
                                    'g:size' => $this->variantAttr($attrs, ['size']),
                                    'g:material' => $this->variantAttr($attrs, ['material']),
                                ], $shippingXml);
                            }

                            continue;
                        }

                        // A price of 0 means the product is unpriced, not free.
                        // Google rejects it either way, and shipping it would
                        // advertise a giveaway — so leave it out of the feed.
                        if ((float) $p->price <= 0) {
                            continue;
                        }

                        $quote = offer_pricing()->quote($p);

                        $this->googleItem($out, $base, $off + [
                            'g:availability' => ($p->isAvailable() || $p->isPreorder()) ? 'in_stock' : 'out_of_stock',
                            'g:price' => $money($quote['was'] ?? $quote['price']),
                            'g:sale_price' => $quote['was'] !== null ? $money($quote['price']) : null,
                            'g:sale_price_effective_date' => self::saleWindow($quote['offer']),
                            'g:color' => collect($p->colors ?? [])->filter()->first(),
                        ], $shippingXml);
                    }
                });

            fwrite($out, "</channel>\n</rss>\n");
            fclose($out);
        }, 200, $headers);
    }

    /**
     * The Meta CSV's price pair: `price` is the regular price, `sale_price`
     * what the piece sells for while an offer (or a compare-at price) takes
     * something off it — the same figures the product page shows, so an ad
     * never quotes a price the page does not. An offer that ends drops the
     * sale price at the next scheduled fetch.
     *
     * @param  array{price: float, was: ?float}  $quote  OfferPricing::quote()
     * @return array{price: string, sale_price: string}
     */
    protected function metaPrices(array $quote, string $currency): array
    {
        $money = fn (float $v) => number_format($v, 2, '.', '').' '.$currency;

        return [
            'price' => $money($quote['was'] ?? $quote['price']),
            'sale_price' => $quote['was'] !== null ? $money($quote['price']) : '',
            // When the offer runs out, so Meta stops showing the sale price at
            // the same moment the website does, even between feed fetches.
            'sale_price_effective_date' => self::saleWindow($quote['offer'] ?? null) ?? '',
        ];
    }

    /**
     * The sale's window as both feeds want it: "start/end" in ISO 8601, in the
     * shop's own time. Null unless the offer carries a deadline (Offer.ends_at).
     */
    protected static function saleWindow(?\App\Models\Offer $offer): ?string
    {
        if (! $offer?->ends_at) {
            return null;
        }

        $format = fn (\Illuminate\Support\Carbon $at) => store_time($at)->format('Y-m-d\TH:iP');
        $start = $offer->created_at && $offer->created_at->isPast() ? $offer->created_at : now();

        return $format($start).'/'.$format($offer->ends_at);
    }

    /**
     * Every product both feeds list: the published ones, plus each draft,
     * archived or deleted one, which goes out switched off rather than
     * left out (Meta `status: archived`; Google out of stock and excluded
     * from every destination).
     *
     * Leaving a withdrawn product out of the file is not enough. A scheduled
     * feed on an "update" schedule never deletes what it stops seeing, and an
     * item the API sync or an older feed put there stays in the catalogue —
     * so drafts kept running in catalogue ads. An explicit "off" is honoured
     * whatever put the item there, keeps its ads history, and flips back on at
     * the next fetch when the product is published again.
     *
     * The closure around the ?category= match is load-bearing: without it the
     * orWhereHas escapes the rest of the query, which once compiled to
     * "(published AND pivot-match) OR primary-match" and fed DRAFTS as live.
     */
    protected function feedProducts(): Builder
    {
        return Product::withTrashed()
            ->with(['images', 'category', 'categories', 'variants'])
            ->when(request('category'), function ($q, $slug) {
                $q->where(fn ($w) => $w->whereHas('categories', fn ($c) => $c->where('slug', $slug))
                    ->orWhereHas('category', fn ($c) => $c->where('slug', $slug)));
            })
            // Live items first, so a reader of the file sees the catalogue
            // before the withdrawn tail.
            ->orderByRaw("CASE WHEN status = 'published' AND deleted_at IS NULL THEN 0 ELSE 1 END")
            ->orderBy('id');
    }

    /** Whether a product is on sale in the shop, as opposed to withdrawn. */
    protected function isLive(Product $product): bool
    {
        return $product->status === 'published' && ! $product->trashed();
    }

    /**
     * Write one <item>, dropping empty fields — Google reads an empty element
     * as a malformed value rather than an absent one. An array value repeats
     * the element, which is how additional_image_link carries more than one.
     *
     * @param  array<string, string|array<int, string>|null>  $fields
     * @param  array<string, string|null>  $over
     */
    protected function googleItem($out, array $fields, array $over, string $trailingXml = ''): void
    {
        fwrite($out, "<item>\n");

        foreach (array_replace($fields, $over) as $name => $value) {
            foreach ((array) $value as $single) {
                if ($single === null || $single === '') {
                    continue;
                }

                fwrite($out, $this->el($name, (string) $single));
            }
        }

        fwrite($out, $trailingXml."</item>\n");
    }

    /** One element, escaped so a stray & or < in a title cannot break the feed. */
    protected function el(string $name, string $value): string
    {
        return '  <'.$name.'>'.htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</'.$name.">\n";
    }

    /** Read a named variant attribute regardless of how it was capitalised. */
    protected function variantAttr(Collection $attrs, array $names): ?string
    {
        foreach ($attrs as $key => $value) {
            if (in_array(strtolower((string) $key), $names, true)) {
                return (string) $value;
            }
        }

        return null;
    }

    /**
     * The `video[N].url` cells for one product, always MAX_VIDEOS wide so every
     * row lines up with the header.
     *
     * Meta downloads and re-hosts the file, so only a direct link to the video
     * itself works — a YouTube or Vimeo watch page is a player, not a file, and
     * is skipped rather than sent and rejected.
     *
     * @return array<string, string>
     */
    protected function videoColumns(Product $product): array
    {
        // metaVideoUrls() is empty when the owner switched Meta video off for
        // this product. The feed runs on a *replace* schedule, so blank cells
        // take the videos off Meta's copy of the item at the next fetch.
        $urls = collect($product->metaVideoUrls())
            ->map(fn ($url) => $this->absUrl($url))
            ->take(self::MAX_VIDEOS)
            ->values();

        $cells = [];
        foreach (range(0, self::MAX_VIDEOS - 1) as $i) {
            $cells["video[{$i}].url"] = $urls->get($i, '');
        }

        return $cells;
    }

    /** Make a stored relative image path into an absolute URL. */
    protected function absUrl(string $url): string
    {
        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
            return $url;
        }

        return rtrim(config('app.url'), '/').'/'.ltrim($url, '/');
    }
}
