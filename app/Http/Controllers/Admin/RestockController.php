<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\RestockItem;
use App\Support\ProductThumbs;
use Illuminate\Http\Request;

/** Admin → Buying & costs → Restock list: products put aside to reorder. */
class RestockController extends Controller
{
    public function index()
    {
        $items = RestockItem::whereHas('product')
            ->with('product.images', 'purchaseOrder:id,po_number,status')
            ->oldest('id')->get();

        $sold = OrderItem::query()
            ->whereIn('product_id', $items->pluck('product_id'))
            ->whereHas('order', fn ($q) => $q->whereNotIn('status', Order::NOT_SALES)->where('created_at', '>=', now()->subDays(30)))
            ->selectRaw('product_id, SUM(quantity) as qty')
            ->groupBy('product_id')->pluck('qty', 'product_id');

        [$waiting, $ordered] = $items->partition(fn (RestockItem $i) => $i->purchase_order_id === null);

        return view('admin.restock.index', [
            'waiting' => $waiting->values(),
            'ordered' => $ordered->values(),
            'sold' => $sold,
            'thumbs' => $items->mapWithKeys(fn ($i) => [$i->product_id => ProductThumbs::url($i->product)])->all(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['product_id' => ['required', 'integer', 'exists:products,id']]);
        RestockItem::add([$data['product_id']]);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'waiting' => RestockItem::waiting()->count()]);
        }

        return back()->with('success', 'Added to the restock list.');
    }

    public function destroy(RestockItem $restockItem)
    {
        $restockItem->delete();

        return back()->with('success', 'Taken off the restock list.');
    }
}
