<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\RestockItem;
use App\Models\ShipToAddress;
use App\Models\Supplier;
use App\Services\PurchaseOrderPdf;
use App\Support\ProductThumbs;
use App\Support\PurchaseOrderLines;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PurchaseOrderController extends Controller
{
    public function index(Request $request)
    {
        $orders = PurchaseOrder::with('supplier')
            ->withCount('items')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('supplier'), fn ($q, $s) => $q->where('supplier_id', $s))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.purchase-orders.index', [
            'orders' => $orders,
            'statuses' => PurchaseOrder::STATUSES,
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'summary' => [
                'open' => PurchaseOrder::whereNotIn('status', ['received', 'cancelled'])->count(),
                'value_open' => (float) PurchaseOrder::whereNotIn('status', ['received', 'cancelled'])->sum('total_cost'),
            ],
        ]);
    }

    public function create(Request $request)
    {
        $order = new PurchaseOrder([
            'currency' => 'USD', 'status' => 'pending', 'supplier_id' => $request->query('supplier'),
            // Usually the same forwarder every time — start from the last one used.
            'ship_to' => PurchaseOrder::whereNotNull('ship_to')->latest('id')->value('ship_to'),
        ]);

        return view('admin.purchase-orders.form', [
            'order' => $order,
            'suppliers' => Supplier::orderBy('name')->get(),
            'statuses' => PurchaseOrder::STATUSES,
            'products' => Product::orderBy('name')->get(['id', 'name', 'sku']),
            'restockCount' => RestockItem::waiting()->count(),
            'addresses' => ShipToAddress::forForm(),
            'initialItems' => $this->initialItems($order, $this->startingProducts($request)),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateData($request);
        $po = DB::transaction(function () use ($data, $request) {
            $po = PurchaseOrder::create($data);
            $this->syncItems($po, $request);
            $po->recalculateTotal();

            return $po;
        });

        if ($request->expectsJson()) {
            return $this->autosaved($po);
        }

        return redirect()->route('admin.purchase-orders.show', $po)->with('success', 'Purchase order created.');
    }

    public function show(PurchaseOrder $purchaseOrder)
    {
        $purchaseOrder->load('supplier', 'items.product');

        return view('admin.purchase-orders.show', [
            'order' => $purchaseOrder,
            'statuses' => PurchaseOrder::STATUSES,
        ]);
    }

    public function edit(PurchaseOrder $purchaseOrder)
    {
        $purchaseOrder->load('items.product:id,name');

        return view('admin.purchase-orders.form', [
            'order' => $purchaseOrder,
            'suppliers' => Supplier::orderBy('name')->get(),
            'statuses' => PurchaseOrder::STATUSES,
            'products' => Product::orderBy('name')->get(['id', 'name', 'sku']),
            'restockCount' => RestockItem::waiting()->count(),
            'addresses' => ShipToAddress::forForm(),
            'initialItems' => $this->initialItems($purchaseOrder),
        ]);
    }

    /**
     * Products a new PO opens with, from the restock list ("products[]=3") or
     * the product list's bulk bar ("products=3,7"). Kept in the order given.
     *
     * @return array<int, int>
     */
    protected function startingProducts(Request $request): array
    {
        $ids = $request->query('products', []);

        return collect(is_array($ids) ? $ids : explode(',', (string) $ids))
            ->filter(fn ($id) => is_scalar($id))->map(fn ($id) => (int) $id)->filter()->unique()->take(200)->values()->all();
    }

    /** Build the line-item seed array for the Alpine form (old input → existing items → chosen products → one blank row). */
    protected function initialItems(PurchaseOrder $po, array $productIds = []): array
    {
        if (old('items')) {
            return array_values(old('items'));
        }

        $items = $po->exists ? $po->items->map(fn ($i) => $this->formItem($i))->all() : [];

        if (! $items && $productIds) {
            $lines = PurchaseOrderLines::for(
                Product::with('images', 'variants')->whereIn('id', $productIds)->get(),
                $po->currency ?: 'USD',
            );
            $items = collect($productIds)->map(fn ($id) => $lines[$id] ?? null)->filter()->values()->all();
        }

        return $items ?: [$this->blankItem()];
    }

    /**
     * One saved line item in the shape the Alpine form edits. An item saved
     * without variant rows gets one plain row holding its qty, because the
     * form counts quantity from the variant rows only (otherwise it would
     * show 0 and the next autosave would drop the item).
     */
    protected function formItem(PurchaseOrderItem $i, bool $asCopy = false): array
    {
        $variants = collect($i->variants ?: [])
            ->map(fn ($v) => ['attrs' => (object) ($v['attrs'] ?? []), 'qty' => (int) ($v['qty'] ?? 0)])
            ->values()->all();
        if (! $variants && $i->qty > 0) {
            $variants = [['attrs' => (object) [], 'qty' => (int) $i->qty]];
        }

        return [
            'product_id' => $i->product_id,
            'linked_name' => $i->product?->name,
            'product_name' => $i->product_name,
            'sku' => $i->sku,
            'qty' => $i->qty,
            'unit_cost' => (float) $i->unit_cost,
            'target_price' => $i->target_price !== null ? (float) $i->target_price : null,
            // A copy into a new PO has not been received yet.
            'received_qty' => $asCopy ? 0 : $i->received_qty,
            'product_link' => $i->product_link,
            'image_url' => $i->image_url,
            'attribute_names' => $i->attribute_names ?: [],
            'variants' => $variants,
        ];
    }

    /**
     * Earlier purchase orders for the "Add from an earlier PO" picker on the
     * PO form: newest first, searchable by PO number, supplier, or the name /
     * SKU of anything ordered on it.
     */
    public function earlier(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';

        $orders = PurchaseOrder::with('supplier:id,name')
            ->withCount('items')
            ->when($request->integer('except'), fn ($query, $id) => $query->whereKeyNot($id))
            ->when($request->integer('supplier'), fn ($query, $id) => $query->where('supplier_id', $id))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('po_number', 'like', $like)
                ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', $like))
                ->orWhereHas('items', fn ($i) => $i->where('product_name', 'like', $like)->orWhere('sku', 'like', $like))))
            ->has('items')
            ->latest('ordered_at')->latest('id')
            ->limit(40)
            ->get();

        return response()->json(['results' => $orders->map(fn (PurchaseOrder $po) => [
            'id' => $po->id,
            'po_number' => $po->po_number,
            'supplier' => $po->supplier?->name,
            'ordered_at' => $po->ordered_at?->format('j M Y'),
            'status' => $po->statusLabel(),
            'currency' => $po->currency ?: 'USD',
            'total' => (float) $po->total_cost,
            'items_count' => $po->items_count,
            'items_url' => route('admin.purchase-orders.items', $po),
        ])->values()]);
    }

    /** An earlier PO's line items, ready to copy into the PO being edited. */
    public function items(PurchaseOrder $purchaseOrder)
    {
        $purchaseOrder->load('items.product:id,name');

        return response()->json([
            'po_number' => $purchaseOrder->po_number,
            'currency' => $purchaseOrder->currency ?: 'USD',
            'items' => $purchaseOrder->items->map(fn ($i) => $this->formItem($i, true))->values(),
        ]);
    }

    /**
     * Our own products, for the "Add from your products" picker on the PO form
     * and for filling a line whose name was typed or taken from the
     * suggestions (name=, exact). "list" narrows it to what is low in stock or
     * still waiting on the restock list.
     */
    public function products(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
        $name = trim((string) $request->query('name', ''));
        $list = (string) $request->query('list', 'all');

        $products = Product::with('images', 'variants')
            ->when($name !== '', fn ($query) => $query->whereRaw('LOWER(name) = ?', [mb_strtolower($name)]))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('sku', 'like', $like)))
            ->when($list === 'low', fn ($query) => $query->lowStock()->orderBy('stock_quantity'))
            ->when($list === 'restock', fn ($query) => $query->whereIn('id', RestockItem::waiting()->select('product_id')))
            ->orderBy('name')
            ->limit($name !== '' ? 1 : 200)
            ->get();

        $lines = PurchaseOrderLines::for($products, (string) $request->query('currency', 'USD'), (float) $request->query('rate', 0));
        $restock = RestockItem::with('purchaseOrder:id,po_number')
            ->whereIn('product_id', $products->pluck('id'))->get()->keyBy('product_id');
        $lowAt = Product::lowStockAt();

        return response()->json(['results' => $products->map(fn (Product $p) => [
            'id' => $p->id,
            'name' => $p->name,
            'sku' => $p->sku,
            'thumb' => ProductThumbs::url($p),
            'stock' => $p->manage_stock ? (int) $p->stock_quantity : null,
            'low' => $p->manage_stock && $p->stock_quantity <= $lowAt,
            'draft' => $p->status !== 'published',
            'restock' => $restock->has($p->id) && $restock[$p->id]->purchase_order_id === null,
            'on_po' => $restock->get($p->id)?->purchaseOrder?->po_number,
            'item' => $lines[$p->id],
        ])->values()]);
    }

    protected function blankItem(): array
    {
        return [
            'product_name' => '', 'sku' => '', 'qty' => 0, 'unit_cost' => 0, 'target_price' => null,
            'received_qty' => 0, 'product_link' => '', 'image_url' => '',
            'attribute_names' => [], 'variants' => [['attrs' => [], 'qty' => 1]],
        ];
    }

    public function update(Request $request, PurchaseOrder $purchaseOrder)
    {
        $data = $this->validateData($request, $purchaseOrder);

        // Saving replaces every line, and the form saves itself while it is
        // being typed in: all or nothing, one save at a time, so a failure
        // midway cannot leave the order without its lines and two saves that
        // overlap cannot leave them twice.
        DB::transaction(function () use ($purchaseOrder, $data, $request) {
            PurchaseOrder::whereKey($purchaseOrder->getKey())->lockForUpdate()->first(['id']);
            $purchaseOrder->update($data);
            $this->syncItems($purchaseOrder, $request);
            $purchaseOrder->recalculateTotal();
        });

        if ($request->expectsJson()) {
            return $this->autosaved($purchaseOrder);
        }

        // "Split into 2 POs" on the form saves, then opens the split box there.
        $split = $request->input('then') === 'split' ? ['split' => 1] : [];

        return redirect()->route('admin.purchase-orders.show', [$purchaseOrder] + $split)->with('success', 'Purchase order updated.');
    }

    /**
     * Move the ticked lines, or part of their quantity, off this PO onto a new
     * one (owner, 2 Jan 2027). qty[line][row] is how many pieces of each variant
     * row go; a line with no qty goes whole. Courier cost and tracking stay
     * here: they belong to one parcel, and copying them would count it twice.
     */
    public function split(Request $request, PurchaseOrder $purchaseOrder)
    {
        $data = $request->validate([
            'items' => ['required', 'array'],
            'items.*' => ['integer'],
            'qty' => ['nullable', 'array'],
            'qty.*' => ['array'],
            'qty.*.*' => ['nullable', 'integer', 'min:0'],
            'version' => ['nullable', 'string'],
        ], ['items.required' => 'Tick the products to move to the new PO.']);
        $ids = collect($data['items'])->map(fn ($id) => (int) $id)->unique()->values();

        [$new, $pieces] = DB::transaction(function () use ($purchaseOrder, $ids, $data) {
            $po = PurchaseOrder::whereKey($purchaseOrder->getKey())->lockForUpdate()->firstOrFail();
            $lines = $po->items()->get()->keyBy('id');
            $refuse = fn (string $why) => throw ValidationException::withMessages(['items' => $why]);

            // A page left open while the order was saved or split elsewhere is
            // ticking lines and quantities that are no longer there.
            if ($ids->diff($lines->keys())->isNotEmpty() || (isset($data['version']) && $data['version'] !== $po->linesVersion())) {
                $refuse('This purchase order changed since the page was opened. Tick the products again.');
            }

            $moves = [];
            foreach ($ids as $id) {
                $rows = $lines[$id]->qtyRows();
                $asked = $data['qty'][$id] ?? null;
                $moves[$id] = array_map(fn ($row, $r) => $asked === null ? $row['qty'] : (int) ($asked[$r] ?? 0), $rows, array_keys($rows));
                foreach ($rows as $r => $row) {
                    if ($moves[$id][$r] > $row['qty']) {
                        $refuse($lines[$id]->product_name.': only '.$row['qty'].' can be moved, not '.$moves[$id][$r].'.');
                    }
                }
            }

            $pieces = array_sum(array_map('array_sum', $moves));
            if ($pieces === 0) {
                $refuse('Enter how many pieces to move to the new PO.');
            }
            if ($pieces >= $lines->sum(fn ($line) => array_sum(array_column($line->qtyRows(), 'qty')))) {
                $refuse('Leave at least one piece on this PO.');
            }

            $new = $po->replicate(['po_number', 'courier_cost', 'courier_name', 'courier_tracking', 'total_cost']);
            $new->po_number = $po->nextSplitNumber();
            $new->save();
            foreach ($moves as $id => $move) {
                $lines[$id]->moveTo($new, $move);
            }

            foreach ([$po, $new] as $order) {
                $order->unsetRelation('items');
                $order->recalculateTotal();
                RestockItem::follow($order);
            }

            return [$new, $pieces];
        });

        return redirect()->route('admin.purchase-orders.show', $new)->with('success',
            $pieces.' '.Str::plural('piece', $pieces).' moved from '.$purchaseOrder->po_number.' to this new PO, '.$new->po_number.'.');
    }

    /**
     * Reply to the edit form's background autosave. A new PO is created on its
     * first autosave, so the form needs the URLs to keep saving to that record
     * and the generated PO number / order date to keep them from being blanked.
     */
    protected function autosaved(PurchaseOrder $po)
    {
        return response()->json([
            'ok' => true,
            'id' => $po->id,
            'po_number' => $po->po_number,
            'ordered_at' => $po->ordered_at?->format('Y-m-d'),
            'total_cost' => (float) $po->total_cost,
            'update_url' => route('admin.purchase-orders.update', $po),
            'edit_url' => route('admin.purchase-orders.edit', $po),
            'show_url' => route('admin.purchase-orders.show', $po),
            'saved_at' => store_time(now())->format('g:i a'),
        ]);
    }

    public function updateStatus(Request $request, PurchaseOrder $purchaseOrder)
    {
        $data = $request->validate([
            'status' => ['required', 'in:'.implode(',', array_keys(PurchaseOrder::STATUSES))],
        ]);

        $update = ['status' => $data['status']];
        if ($data['status'] === 'received' && ! $purchaseOrder->arrived_at) {
            $update['arrived_at'] = store_time(now())->toDateString();
        }
        $purchaseOrder->update($update);
        RestockItem::follow($purchaseOrder);

        return back()->with('success', 'Status updated to '.$purchaseOrder->statusLabel().'.');
    }

    public function destroy(PurchaseOrder $purchaseOrder)
    {
        $purchaseOrder->delete();

        return redirect()->route('admin.purchase-orders.index')->with('success', 'Purchase order deleted.');
    }

    /**
     * Shared by store and update. $purchaseOrder is the one being edited, so it
     * may keep its own number; any other PO's number is refused here with a
     * message, where it used to reach the database's unique index and come
     * back as a 500 (25 Dec 2026).
     */
    protected function validateData(Request $request, ?PurchaseOrder $purchaseOrder = null): array
    {
        return $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'status' => ['required', 'in:'.implode(',', array_keys(PurchaseOrder::STATUSES))],
            'po_number' => [
                'nullable', 'string', 'max:40',
                Rule::unique('purchase_orders', 'po_number')->ignore($purchaseOrder?->getKey()),
            ],
            'currency' => ['nullable', 'string', 'max:8'],
            'exchange_rate' => ['nullable', 'numeric', 'min:0'],
            'courier_name' => ['nullable', 'string', 'max:2000'],
            'courier_tracking' => ['nullable', 'string', 'max:10000'],
            'courier_cost' => ['nullable', 'numeric', 'min:0'],
            'processing_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'expected_at' => ['nullable', 'date'],
            'ordered_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'ship_to' => ['nullable', 'string', 'max:5000'],
        ], [
            'po_number.unique' => 'Another purchase order already uses this number.',
        ]);
    }

    /** Replace the PO's line items from the submitted rows (variant-aware). */
    protected function syncItems(PurchaseOrder $po, Request $request): void
    {
        $rows = collect($request->input('items', []))
            ->map(function ($r) {
                $attrNames = array_values(array_filter(array_map('trim', (array) (json_decode((string) ($r['attribute_names_json'] ?? '[]'), true) ?: []))));
                $variants = collect(json_decode((string) ($r['variants_json'] ?? '[]'), true) ?: [])
                    ->map(fn ($v) => ['attrs' => (array) ($v['attrs'] ?? []), 'qty' => max(0, (int) ($v['qty'] ?? 0))])
                    ->filter(fn ($v) => $v['qty'] > 0)
                    ->values()->all();

                // Total qty = sum of variant qtys, or the plain qty field when no variants.
                $qty = $variants ? array_sum(array_column($variants, 'qty')) : max(0, (int) ($r['qty'] ?? 0));

                return [
                    'product_id' => (int) ($r['product_id'] ?? 0) ?: null,
                    'product_name' => trim((string) ($r['product_name'] ?? '')),
                    'sku' => trim((string) ($r['sku'] ?? '')) ?: null,
                    'qty' => $qty,
                    'unit_cost' => (float) ($r['unit_cost'] ?? 0),
                    'target_price' => ($r['target_price'] ?? '') !== '' ? (float) $r['target_price'] : null,
                    'received_qty' => max(0, (int) ($r['received_qty'] ?? 0)),
                    'product_link' => trim((string) ($r['product_link'] ?? '')) ?: null,
                    'image_url' => trim((string) ($r['image_url'] ?? '')) ?: null,
                    'attribute_names' => $attrNames ?: null,
                    'variants' => $variants ?: null,
                ];
            })
            ->filter(fn ($r) => $r['product_name'] !== '' && $r['qty'] > 0)
            ->values();

        // A product deleted for good since the form was opened must not fail the save.
        $known = Product::withTrashed()->whereIn('id', $rows->pluck('product_id')->filter())->pluck('id')->all();

        $po->items()->delete();
        foreach ($rows as $row) {
            $row['product_id'] = in_array($row['product_id'], $known, true) ? $row['product_id'] : null;
            $po->items()->create($row);
        }

        RestockItem::follow($po);
    }

    /** Fetch a product image (og:image) from a supplier URL for the form preview. */
    public function fetchImage(Request $request)
    {
        $url = $request->input('url');
        if (! $url || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return response()->json(['ok' => false]);
        }

        try {
            // A pasted supplier link: only a public web address is opened,
            // never this server or the host's own network (SafeRemoteFetch).
            $html = (string) \App\Support\SafeRemoteFetch::get($url, 8);
            if (preg_match('/<meta[^>]+property=["\']og:image["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)
                || preg_match('/<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']og:image["\']/i', $html, $m)) {
                return response()->json(['ok' => true, 'image' => $m[1]]);
            }
        } catch (\Throwable $e) {
            // ignore
        }

        return response()->json(['ok' => false]);
    }

    /** The purchase order as a PDF to send the supplier. */
    public function pdf(PurchaseOrder $purchaseOrder, PurchaseOrderPdf $pdf)
    {
        return $pdf->download($purchaseOrder);
    }

    /** Export a purchase order's items to an Excel-friendly CSV. */
    public function export(PurchaseOrder $purchaseOrder)
    {
        $purchaseOrder->load('supplier', 'items');
        $filename = $purchaseOrder->po_number.'.csv';

        return response()->streamDownload(function () use ($purchaseOrder) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['PO', $purchaseOrder->po_number, 'Supplier', $purchaseOrder->supplier->name ?? '']);
            fputcsv($out, []);
            fputcsv($out, ['Product', 'SKU', 'Variant', 'Qty', 'Unit cost ('.$purchaseOrder->currency.')', 'Line total', 'Product link']);
            foreach ($purchaseOrder->items as $it) {
                if ($it->variants) {
                    foreach ($it->variants as $v) {
                        $variant = collect($v['attrs'] ?? [])->map(fn ($val, $k) => "$k: $val")->implode(', ');
                        fputcsv($out, [$it->product_name, $it->sku, $variant, $v['qty'] ?? 0, $it->unit_cost, ($v['qty'] ?? 0) * (float) $it->unit_cost, $it->product_link]);
                    }
                } else {
                    fputcsv($out, [$it->product_name, $it->sku, '', $it->qty, $it->unit_cost, $it->lineTotal(), $it->product_link]);
                }
            }
            fputcsv($out, []);
            fputcsv($out, ['', '', '', '', 'Items', $purchaseOrder->itemsSubtotal()]);
            fputcsv($out, ['', '', '', '', 'Courier', $purchaseOrder->courier_cost]);
            fputcsv($out, ['', '', '', '', 'Total', $purchaseOrder->total_cost]);
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
