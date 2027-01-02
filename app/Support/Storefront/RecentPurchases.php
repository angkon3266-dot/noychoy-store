<?php

namespace App\Support\Storefront;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\Cache;

/**
 * The "Farhana in Dhaka purchased …" pop-up (owner, 2026-12-04, after seeing
 * it on paakhihome.com).
 *
 * Real orders only. Nothing here is invented: no made-up buyers, no
 * shuffled-in fillers when the week is quiet. A quiet week shows nothing,
 * which is the honest answer. Cancelled, returned and partial (= cancelled,
 * owner rule 2026-10-06) orders never count.
 *
 * What a shopper learns about a buyer is the first name and whether the
 * parcel went inside or outside Dhaka. Orders store no finer place than
 * that, and the surname, phone and address never leave the server.
 */
class RecentPurchases
{
    public const CACHE_KEY = 'storefront:recent-purchases';

    public const DAYS = 7;

    public const LIMIT = 12;

    public static function enabled(): bool
    {
        return (bool) theme('show_purchase_pop', true);
    }

    /** @return list<array{name: ?string, inside: bool, product: string, url: string, image: ?string, at: int}> */
    public static function list(): array
    {
        if (! self::enabled()) {
            return [];
        }

        return Cache::remember(self::CACHE_KEY, 300, fn () => self::build());
    }

    public static function build(): array
    {
        $orders = Order::query()
            ->whereNotIn('status', Order::NOT_SALES)
            ->where('created_at', '>=', now()->subDays(self::DAYS))
            ->latest()
            ->limit(self::LIMIT * 3)
            ->with('items:id,order_id,product_id,price')
            ->get(['id', 'customer_name', 'is_inside_dhaka', 'created_at']);

        $productIds = $orders->flatMap(fn ($o) => $o->items->pluck('product_id'))->filter()->unique();
        $products = Product::inShopAll()->with('images')->whereIn('id', $productIds)->get()->keyBy('id');

        $out = [];
        foreach ($orders as $order) {
            $name = self::firstName((string) $order->customer_name);
            if ($name === false) {
                continue;   // a test order
            }

            // The dearest piece in the order that is still on sale here, and not
            // in a category kept off the homepage, where this pops up too.
            $item = $order->items
                ->filter(fn ($i) => $products->has($i->product_id))
                ->sortByDesc('price')
                ->first();
            $product = $item ? $products->get($item->product_id) : null;
            if (! $product || ! $product->thumbnail) {
                continue;
            }

            $out[] = [
                'name' => $name,
                'inside' => (bool) $order->is_inside_dhaka,
                'product' => $product->name,
                'url' => route('product.show', $product),
                'image' => image_variant($product->thumbnail, 450) ?: $product->thumbnail,
                'at' => $order->created_at->getTimestamp(),
            ];

            if (count($out) >= self::LIMIT) {
                break;
            }
        }

        return $out;
    }

    /**
     * "farhana akter" → "Farhana". Null when there is no usable name (the
     * pop-up then says "Someone"); false for an obvious test order.
     */
    public static function firstName(string $full): string|null|false
    {
        $full = trim(preg_replace('/\s+/u', ' ', $full));
        if (preg_match('/\b(test|testing|demo|asdf)\b/i', $full)) {
            return false;
        }

        // Skip honorifics so "Md. Abdur Rahman" reads "Abdur", not "Md".
        $words = array_values(array_filter(explode(' ', $full), fn ($w) => ! preg_match('/^(md|mohammad|mohammed|muhammad|mst|mrs?|ms|miss|dr|sk|sheikh)\.?$/i', $w)));
        $first = preg_replace('/[^\p{L}\p{M}\-]/u', '', $words[0] ?? '');

        if (mb_strlen($first) < 2 || mb_strlen($first) > 16) {
            return null;
        }

        // NAZMA or nazma → Nazma. Bangla script has no case and is left as typed.
        return mb_convert_case(mb_strtolower($first), MB_CASE_TITLE);
    }
}
