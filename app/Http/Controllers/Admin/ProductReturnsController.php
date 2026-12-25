<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\GrowthInsights;
use App\Support\DateRange;
use App\Support\ProductThumbs;
use Illuminate\Http\Request;

/**
 * Catalogue → Returns (owner, 2026-12-25): every product with how many times
 * it came back and its return rate, sortable by either. The dashboard's "What
 * gets refused" card shows only the ten worst.
 */
class ProductReturnsController extends Controller
{
    /** Column => its heading. The first click on a heading sorts high to low. */
    public const SORTS = [
        'came_back' => 'Came back',
        'rate' => 'Return rate',
        'delivered' => 'Delivered',
        'cancelled' => 'Cancelled',
    ];

    protected const NONE = ['delivered' => 0, 'came_back' => 0, 'alone' => 0, 'cancelled' => 0, 'parcels' => 0, 'rate' => null, 'few' => true];

    public function index(Request $request, GrowthInsights $insights)
    {
        // Everything so far unless asked: one month of one piece says little.
        $range = DateRange::fromRequest($request, 'all');
        $sort = (string) $request->query('sort');
        $sort = isset(self::SORTS[$sort]) ? $sort : 'came_back';
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';

        $report = $insights->productReturns($range);

        // Every product in the shop, and any deleted one that was ordered in
        // the window: its returns still happened.
        $rows = Product::withTrashed()->with('images')
            ->where(fn ($q) => $q->whereNull('deleted_at')->orWhereIn('id', array_keys($report['products'])))
            ->get()
            ->map(fn (Product $p) => ($report['products'][$p->id] ?? self::NONE) + [
                'product' => $p,
                'thumb' => ProductThumbs::url($p),
            ])
            ->sort(function (array $a, array $b) use ($sort, $dir) {
                // By rate, one return out of one parcel is 100% and would sit
                // on top of everything. Pieces with too few parcels to judge
                // come after the rest, and unsold ones last, either way round.
                if ($sort === 'rate') {
                    $group = fn (array $r) => $r['rate'] === null ? 2 : (int) $r['few'];
                    if ($group($a) !== $group($b)) {
                        return $group($a) <=> $group($b);
                    }
                }

                $by = $a[$sort] <=> $b[$sort];

                return ($dir === 'asc' ? $by : -$by)
                    ?: [$b['came_back'], $b['rate'] ?? -1, $b['delivered']] <=> [$a['came_back'], $a['rate'] ?? -1, $a['delivered']]
                    ?: strcasecmp($a['product']->name, $b['product']->name);
            })
            ->values();

        return view('admin.products.returns', [
            'range' => $range,
            'sort' => $sort,
            'dir' => $dir,
            'sorts' => self::SORTS,
            'shop' => $report['shop'],
            'rows' => $rows,
        ]);
    }
}
