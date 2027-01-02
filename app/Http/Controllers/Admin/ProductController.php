<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\ContentTemplate;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\PurchaseOrderItem;
use App\Models\RestockItem;
use App\Services\AdminAlerts;
use App\Services\ImageOptimizer;
use App\Services\NotificationService;
use App\Services\StockAlertService;
use App\Services\WatermarkService;
use App\Support\MediaUsage;
use App\Support\Storefront\PdpPoints;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    /**
     * The product list as the filters in the URL describe it.
     *
     * Shared with the CSV export, so "export" means exactly the list the admin
     * is looking at — the search, the category, the status — and not silently
     * the whole catalogue.
     */
    private function filtered(Request $request)
    {
        return Product::query()
            ->search($request->query('q'))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('type') === 'simple', fn ($q) => $q->where('has_variants', false))
            ->when($request->query('type') === 'variable', fn ($q) => $q->where('has_variants', true))
            // Pre-order by its own tick or its category's, as the shop sees it.
            ->when($request->query('preorder') === 'yes', fn ($q) => $q->preorder())
            ->when($request->query('preorder') === 'no', fn ($q) => $q->preorder(false))
            // Filter by category — matches the primary category or any pivot category.
            ->when($request->query('category'), fn ($q, $cid) => $q->where(fn ($w) => $w
                ->where('category_id', (int) $cid)
                ->orWhereHas('categories', fn ($c) => $c->where('categories.id', (int) $cid))))
            ->when($request->query('tag'), fn ($q, $tag) => $q->where('tags', 'like', "%{$tag}%"))
            ->when($request->query('custom'), fn ($q, $c) => $q->where(fn ($w) => $w
                ->where('custom_value', 'like', "%{$c}%")
                ->orWhere('custom_label', 'like', "%{$c}%")
                ->orWhere('custom_fields', 'like', "%{$c}%")));
    }

    public function index(Request $request)
    {
        $products = $this->filtered($request)
            // images: every row's quick-edit panel lists them (two queries a
            // row without this — 220+ on "show all").
            ->with('primaryImage', 'category', 'categories', 'images')
            ->with(['variants' => fn ($q) => $q->where('is_preorder', true)->where('is_active', true)]);

        // Sort: newest (default), product ID (serial), name, price, stock.
        $products = match ($request->query('sort')) {
            'serial' => $products->orderByRaw('serial IS NULL')->orderBy('serial'),
            'name' => $products->orderBy('name'),
            'price' => $products->orderBy('price'),
            'price_desc' => $products->orderByDesc('price'),
            'stock' => $products->orderBy('stock_quantity'),
            default => $products->latest(),
        };

        // Per-page: lets the admin show more rows to select many at once.
        $perPage = $request->query('per_page', 20);
        $perPage = $perPage === 'all'
            ? max(1, (clone $products)->count())
            : (in_array((int) $perPage, [20, 50, 100, 200], true) ? (int) $perPage : 20);

        $products = $products->paginate($perPage)->withQueryString();

        // Tag suggestions for the filter dropdown.
        $allTags = Product::whereNotNull('tags')->where('tags', '!=', '')->pluck('tags')
            ->flatMap(fn ($t) => array_map('trim', explode(',', $t)))->filter()->unique()->sort()->values();

        $bulkCategories = Category::orderBy('name')->get(['id', 'name', 'slug']);
        $sourceLinks = $this->sourceLinks($products->getCollection());

        return view('admin.products.index', compact('products', 'allTags', 'bulkCategories', 'sourceLinks'));
    }

    /**
     * The supplier link to show above each listed product, keyed by product
     * id: its own saved link, else the link on the latest purchase-order line
     * for it (matched by product, or by exactly the same name).
     */
    protected function sourceLinks(Collection $products): array
    {
        $links = $products->filter(fn ($p) => filled($p->source_url))
            ->mapWithKeys(fn ($p) => [$p->id => ['url' => $p->source_url, 'from_po' => false]])->all();

        $missing = $products->reject(fn ($p) => isset($links[$p->id]));
        if ($missing->isEmpty()) {
            return $links;
        }

        $poLines = PurchaseOrderItem::forProducts($missing)
            ->whereNotNull('product_link')->where('product_link', 'like', 'http%')
            ->orderByDesc('id')
            ->get(['product_id', 'product_name', 'product_link']);

        foreach ($missing as $p) {
            $line = $poLines->first(fn ($l) => $l->product_id === $p->id)
                ?? $poLines->first(fn ($l) => mb_strtolower(trim($l->product_name)) === mb_strtolower(trim($p->name)));
            if ($line) {
                $links[$p->id] = ['url' => $line->product_link, 'from_po' => true];
            }
        }

        return $links;
    }

    /**
     * This one product's details as a CSV.
     *
     * Same columns as the catalogue export, one row long — for sending a piece
     * to a photographer, a marketplace listing, or a courier who wants the
     * weight and the price in writing.
     */
    public function exportOne(Product $product)
    {
        return $this->productCsv(
            Product::whereKey($product->id)->with(self::EXPORT_RELATIONS),
            Str::slug($product->name).'-details',
        );
    }

    /** The product list the admin is looking at, as a CSV. */
    public function export(Request $request)
    {
        return $this->productCsv(
            $this->filtered($request)->with(self::EXPORT_RELATIONS)->orderBy('name'),
            'products',
        );
    }

    private const EXPORT_RELATIONS = ['category', 'categories', 'images', 'variants', 'approvedReviews'];

    /**
     * Write products out as a CSV.
     *
     * The first eleven columns are exactly what the importer reads, in its
     * order, so an exported file can be edited in Excel and imported straight
     * back. Everything after them is detail the importer ignores.
     */
    private function productCsv($query, string $name)
    {
        $filename = Str::slug(store_name()).'-'.$name.'-'.store_time(now())->format('Y-m-d').'.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ];

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM, so Excel reads Bangla correctly

            fputcsv($out, [
                // The importer's columns, in the importer's order.
                'name', 'product_id', 'price', 'sku', 'category', 'stock', 'status',
                'short_description', 'description', 'meta_description', 'tags',
                // Detail the importer ignores.
                'id', 'slug', 'compare_at_price', 'cost_price', 'transport_cost', 'weight',
                'all_categories', 'colors', 'type', 'variants', 'featured', 'bestseller',
                'preorder', 'custom_fields', 'images', 'videos', 'views', 'loves',
                'reviews', 'average_rating', 'url', 'created_at', 'updated_at',
            ]);

            // Chunked: a catalogue export must not hold every product, its
            // images and its variants in memory at once on a shared host.
            $query->chunk(200, function ($products) use ($out) {
                foreach ($products as $p) {
                    fputcsv($out, [
                        $p->name,
                        $p->serial,
                        $this->plainDecimal($p->price),
                        $p->sku,
                        $p->category?->name,
                        $p->manage_stock ? $p->stock_quantity : '',
                        $p->status,
                        $p->short_description,
                        $p->description,
                        $p->meta_description,
                        $p->tags,
                        $p->id,
                        $p->slug,
                        $this->plainDecimal($p->compare_at_price),
                        $this->plainDecimal($p->cost_price),
                        $this->plainDecimal($p->transport_cost),
                        $this->plainDecimal($p->weight),
                        $p->categories->pluck('name')->join(', '),
                        collect($p->colors ?? [])->join(', '),
                        $p->has_variants ? 'variable' : 'simple',
                        // A variant that inherits the product's price has none
                        // of its own, so the piece is left out rather than
                        // written as a dash with nothing after it.
                        $p->variants->map(fn ($v) => collect([
                            collect($v->attributes ?? [])->map(fn ($val, $key) => "$key: $val")->join(' / '),
                            $this->plainDecimal($v->price),
                            'stock '.$v->stock_quantity,
                            $v->is_preorder ? 'pre-order' : '',
                            $v->sku,
                        ])->filter(fn ($part) => filled($part))->join(' — '))->join(' | '),
                        $p->is_featured ? 'yes' : '',
                        $p->is_bestseller ? 'yes' : '',
                        $p->is_preorder ? 'yes' : '',
                        collect($p->customFieldList())
                            ->map(fn ($f) => ($f['label'] ?? '').': '.($f['value'] ?? ''))->join(' | '),
                        $p->images->pluck('url')->join(' | '),
                        collect($p->video_urls ?? [])->join(' | '),
                        $p->views,
                        $p->loves_count,
                        $p->approvedReviews->count(),
                        $p->average_rating,
                        route('product.show', $p),
                        store_time($p->created_at)?->format('Y-m-d H:i'),
                        store_time($p->updated_at)?->format('Y-m-d H:i'),
                    ]);
                }
            });

            fclose($out);
        }, $filename, $headers);
    }

    /**
     * A price as digits Excel will not reformat, and blank where there is no
     * number — an empty cell reads better than a column of 0.00.
     */
    private function plainDecimal($value): string
    {
        return $value === null || $value === '' ? '' : number_format((float) $value, 2, '.', '');
    }

    public function importForm()
    {
        return view('admin.products.import');
    }

    /**
     * Bulk-create products from an uploaded CSV.
     * Header row expected: name, product_id, price, sku, category, short_description,
     * description, meta_description, stock, status, tags
     */
    public function import(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'extensions:csv,txt', 'max:5120']]);

        // Bulk imports can be large; don't let a slow shared host abort the request.
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        $handle = fopen($request->file('file')->getRealPath(), 'r');
        if (! $handle) {
            return back()->with('error', 'Could not read the file.');
        }

        $header = fgetcsv($handle);
        if (! $header) {
            return back()->with('error', 'The file appears to be empty.');
        }
        // Strip a UTF-8 BOM from the first header cell so "name" matches.
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
        $cols = array_map(fn ($h) => strtolower(trim((string) $h)), $header);
        $colCount = count($cols);

        $categories = Category::all()->keyBy(fn ($c) => strtolower($c->name));
        $created = 0;
        $skipped = 0;
        $errors = [];   // human-readable reasons, capped so the flash stays small
        $row = 1;

        while (($line = fgetcsv($handle)) !== false) {
            $row++;

            // Skip fully blank lines and normalise the row to exactly the header
            // width (CSV rows with extra/missing commas would otherwise crash
            // array_combine with a count mismatch).
            if ($line === [null] || $line === [false]) {
                continue;
            }
            $line = array_slice(array_pad($line, $colCount, null), 0, $colCount);

            // Isolate every row: a bad row (duplicate SKU, over-long field, bad
            // encoding, …) is counted and skipped instead of aborting the whole
            // import with a 500. No wrapping transaction, so good rows persist.
            try {
                $data = array_combine($cols, $line);

                $name = trim((string) ($data['name'] ?? ''));
                if ($name === '') {
                    $skipped++;

                    continue;
                }

                $categoryId = null;
                if (! empty($data['category'])) {
                    $key = strtolower(trim($data['category']));
                    $categoryId = $categories->get($key)?->id;
                    if (! $categoryId) {
                        $cat = Category::create(['name' => trim($data['category']), 'is_active' => true]);
                        $categories->put($key, $cat);
                        $categoryId = $cat->id;
                    }
                }

                // Optional admin-managed product ID (accepts a product_id or
                // serial column). A taken number never blocks the row — the
                // product imports without it and the reason is reported.
                $serial = null;
                $serialRaw = trim((string) ($data['product_id'] ?? $data['serial'] ?? ''));
                if ($serialRaw !== '' && ctype_digit($serialRaw) && (int) $serialRaw >= 1) {
                    $serial = (int) $serialRaw;
                    if (Product::withTrashed()->where('serial', $serial)->exists()) {
                        if (count($errors) < 20) {
                            $errors[] = "Row {$row}: product ID #{$serial} already in use — imported without it";
                        }
                        $serial = null;
                    }
                }

                $product = Product::createUnique([
                    'name' => $name,
                    'serial' => $serial,
                    'sku' => $data['sku'] ?? null,
                    'category_id' => $categoryId,
                    'short_description' => $data['short_description'] ?? null,
                    'description' => $data['description'] ?? null,
                    'meta_description' => $data['meta_description'] ?? null,
                    'price' => is_numeric($data['price'] ?? null) ? (float) $data['price'] : 0,
                    'manage_stock' => isset($data['stock']) && $data['stock'] !== '',
                    'stock_quantity' => (int) ($data['stock'] ?? 0),
                    'in_stock' => true,
                    'status' => in_array(strtolower($data['status'] ?? 'published'), ['draft', 'published']) ? strtolower($data['status'] ?? 'published') : 'published',
                    'tags' => $data['tags'] ?? null,
                ]);
                if ($categoryId) {
                    $product->fileUnder([$categoryId]);
                }
                $created++;
            } catch (\Throwable $e) {
                $skipped++;
                if (count($errors) < 20) {
                    $errors[] = "Row {$row}: ".Str::limit($this->cleanImportError($e->getMessage()), 140);
                }
            }
        }
        fclose($handle);

        $message = "Imported {$created} product(s)".($skipped ? ", skipped {$skipped} row(s)." : '.');

        return redirect()->route('admin.products.index')
            ->with('success', $message)
            ->with('import_errors', $errors);
    }

    /** Turn a raw DB/exception message into something an admin can act on. */
    protected function cleanImportError(string $message): string
    {
        if (Str::contains($message, ['Duplicate entry', '1062'])) {
            return 'Duplicate value (e.g. a SKU that already exists).';
        }
        if (Str::contains($message, ['Data too long', '1406'])) {
            return 'A value is too long for its column.';
        }
        if (Str::contains($message, ['Incorrect string value', '1366'])) {
            return 'Invalid characters (save the CSV as UTF-8).';
        }

        return $message;
    }

    public function create()
    {
        return view('admin.products.form', [
            'product' => new Product(['status' => 'published', 'manage_stock' => true, 'in_stock' => true]),
            'categories' => Category::orderBy('name')->get(),
            'allProducts' => Product::with('primaryImage')->orderBy('name')->get(['id', 'name']),
            'contentTemplates' => ContentTemplate::orderBy('name')->get(['id', 'name', 'sections']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateData($request);
        $product = Product::createUnique($data);

        $this->syncCategories($data, $product);
        $this->syncImages($request, $product);
        $this->syncVideos($request, $product);
        $this->syncVariants($request, $product);
        $this->syncContentSections($request, $product);
        $this->maybeAnnounceProduct($product->fresh());

        return redirect()->route('admin.products.edit', $product)
            ->with('success', 'Product created.');
    }

    /**
     * Fire an early-access notification for a newly published pre-order product
     * (once per product). New non-preorder products are announced in a batch by
     * the notifications:new-arrivals command instead.
     */
    protected function maybeAnnounceProduct(Product $product): void
    {
        if ($product->status !== 'published') {
            return;
        }
        $notify = app(NotificationService::class);

        if ($product->isPreorder() && $product->preorder_announced_at === null && $notify->autoEnabled('notify_preorders')) {
            $notify->broadcast([
                'type' => 'preorder',
                'title' => 'Pre-order now open: '.$product->name,
                'body' => 'Members get early access — reserve yours before it drops.',
                'url' => route('product.show', $product),
                'cta_label' => 'Reserve now',
            ]);
            $product->forceFill(['preorder_announced_at' => now(), 'announced_at' => now()])->saveQuietly();
        }
    }

    public function edit(Product $product)
    {
        $product->load('images', 'variants', 'categories', 'metaSyncStates');

        return view('admin.products.form', [
            'product' => $product,
            'categories' => Category::orderBy('name')->get(),
            'allProducts' => Product::with('primaryImage')->where('id', '!=', $product->id)->orderBy('name')->get(['id', 'name']),
            'contentTemplates' => ContentTemplate::orderBy('name')->get(['id', 'name', 'sections']),
            // For the "Reviews" door at the top of the page.
            'reviewCounts' => $product->reviews()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    /**
     * The "Copy from another product" picker on the edit form: products of any
     * status, by name, SKU or serial, leaving out the one being edited.
     */
    public function copySearch(Request $request)
    {
        $q = trim((string) $request->query('q'));
        if ($q === '' || (mb_strlen($q) < 2 && ! ctype_digit($q))) {
            return response()->json(['results' => []]);
        }

        $products = Product::query()
            ->with('primaryImage')
            ->when($request->integer('except'), fn ($w, $id) => $w->whereKeyNot($id))
            ->where(function ($w) use ($q) {
                $w->where('name', 'like', '%'.$q.'%')->orWhere('sku', 'like', '%'.$q.'%');
                if (ctype_digit($q)) {
                    $w->orWhere('serial', (int) $q);
                }
            })
            ->orderByRaw('CASE WHEN name LIKE ? THEN 0 ELSE 1 END', [$q.'%'])
            ->orderBy('name')
            ->limit(12)
            ->get();

        return response()->json([
            'results' => $products->map(fn (Product $p) => [
                'id' => $p->id,
                'serial' => $p->serial,
                'name' => $p->name,
                'status' => $p->status,
                'thumbnail' => $p->thumbnail,
                'copyable_url' => route('admin.products.copyable', $p),
            ])->values(),
        ]);
    }

    /**
     * What the edit form can copy from a product: its custom fields (in their
     * saved order) and the product page points it shows — its own list, or the
     * one it inherits from its category or the store.
     */
    public function copyable(Product $product)
    {
        return response()->json([
            'name' => $product->name,
            'custom_fields' => $product->customFieldList(),
            'pdp_points' => PdpPoints::for($product)['items'],
            'pdp_points_own' => PdpPoints::clean($product->pdp_points) !== [],
        ]);
    }

    public function update(Request $request, Product $product)
    {
        // Snapshot for back-in-stock + price-drop push triggers.
        $wasAvailable = $product->isAvailable();
        $oldPrice = (float) $product->price;

        $data = $this->validateData($request, $product);
        $product->update($data);

        $this->syncCategories($data, $product);
        $this->syncImages($request, $product);
        $this->applyImageOrder($request, $product);
        $this->syncVideos($request, $product);
        $this->syncVariants($request, $product);
        $this->syncContentSections($request, $product);
        $this->maybeAnnounceProduct($product->fresh());
        app(StockAlertService::class)->handleProductChange($product->fresh(), $wasAvailable, $oldPrice);

        return redirect()->route('admin.products.edit', $product)
            ->with('success', 'Product updated.');
    }

    public function destroy(Product $product)
    {
        $product->delete();

        // Back to the list as it was filtered, not to a fresh page 1.
        return back(fallback: route('admin.products.index'))->with('success', 'Product deleted.');
    }

    /**
     * Renumber the selected products 1..N in creation order (oldest = 1).
     * Deleted products silently release any number in range; a live unselected
     * product holding one is a hard error — we never steal a number in use.
     */
    protected function generateSerials(array $ids)
    {
        $ids = Product::whereIn('id', $ids)->orderBy('id')->pluck('id');
        $n = $ids->count();

        $conflict = Product::whereNotIn('id', $ids)->whereBetween('serial', [1, $n])->first();
        if ($conflict) {
            return back()->with('error', "Can’t renumber 1–{$n}: “{$conflict->name}” (not selected) already uses ID #{$conflict->serial}. Select all products, or change that one first.");
        }

        DB::transaction(function () use ($ids) {
            Product::onlyTrashed()->whereBetween('serial', [1, $ids->count()])->update(['serial' => null]);
            Product::whereIn('id', $ids)->update(['serial' => null]);
            $serial = 0;
            foreach ($ids as $id) {
                Product::where('id', $id)->update(['serial' => ++$serial]);
            }
        });

        return back()->with('success', "Product IDs generated: 1–{$n}, oldest product first.");
    }

    /** Save the admin-typed product IDs (serials) from the list page in one go. */
    /**
     * Save one product's ID as it's typed in the list (auto-saves on blur).
     *
     * If the number is already taken, the two products swap rather than the
     * save failing — renumbering by hand is otherwise a dead end, since every
     * move would first need the other product cleared. The response names what
     * it swapped with so nothing changes invisibly.
     */
    public function updateSerial(Request $request, Product $product)
    {
        // Validated by hand rather than $request->validate(): the app only
        // renders JSON for exceptions on api/* paths (bootstrap/app.php), so a
        // thrown ValidationException here would come back as an HTML redirect
        // that the caller can't read.
        $validator = Validator::make($request->all(), [
            'serial' => ['nullable', 'integer', 'min:1', 'max:999999'],
        ], [
            'serial.min' => 'Product ID must be 1 or higher.',
            'serial.integer' => 'Product ID must be a whole number.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'message' => $validator->errors()->first('serial'),
            ], 422);
        }

        $data = $validator->validated();
        $new = filled($data['serial'] ?? null) ? (int) $data['serial'] : null;
        $old = $product->serial;

        if ($new === $old) {
            return response()->json(['ok' => true, 'serial' => $new, 'message' => 'Saved']);
        }

        // withTrashed: a deleted product still holds its number in the unique index.
        $holder = $new === null ? null : Product::withTrashed()
            ->where('serial', $new)->where('id', '!=', $product->id)->first();

        DB::transaction(function () use ($product, $holder, $new, $old) {
            // Free this row first so a swap can't trip the unique index.
            Product::withTrashed()->whereKey($product->id)->update(['serial' => null]);

            if ($holder) {
                Product::withTrashed()->whereKey($holder->id)->update(['serial' => $old]);
            }

            Product::withTrashed()->whereKey($product->id)->update(['serial' => $new]);
        });

        return response()->json([
            'ok' => true,
            'serial' => $new,
            'swapped_with' => $holder?->name,
            'message' => $holder
                ? 'Swapped with “'.Str::limit($holder->name, 30).'”'.($old ? ' (now #'.$old.')' : ' (ID cleared)')
                : 'Saved',
        ]);
    }

    public function bulkSerials(Request $request)
    {
        $data = $request->validate([
            'serials' => ['required', 'array'],
            'serials.*' => ['nullable', 'integer', 'min:1'],
        ]);

        $serials = collect($data['serials'])->map(fn ($v) => filled($v) ? (int) $v : null);

        $dupes = $serials->filter()->duplicates()->unique();
        if ($dupes->isNotEmpty()) {
            return back()->with('error', 'Duplicate ID'.($dupes->count() > 1 ? 's' : '').' #'.$dupes->implode(', #').' — each product needs a different number.');
        }

        // Conflicts with products outside this save — including deleted ones,
        // which still hold their number in the DB unique index.
        $conflict = Product::withTrashed()
            ->whereNotIn('id', $serials->keys())
            ->whereIn('serial', $serials->filter()->values())
            ->first();
        if ($conflict) {
            return back()->with('error', 'ID #'.$conflict->serial.' is already used by “'.$conflict->name.'”'.($conflict->trashed() ? ' (deleted)' : '').'. Pick another number.');
        }

        DB::transaction(function () use ($serials) {
            // Two-phase write so swapping numbers can't trip the unique index.
            Product::withTrashed()->whereIn('id', $serials->keys())->update(['serial' => null]);
            foreach ($serials->filter() as $id => $serial) {
                Product::withTrashed()->where('id', $id)->update(['serial' => $serial]);
            }
        });

        return back()->with('success', 'Product IDs saved.');
    }

    /** Persist the product's editorial "story sections" from the JSON builder. */
    protected function syncContentSections(Request $request, Product $product): void
    {
        if (! $request->has('content_sections_json')) {
            return;
        }

        $raw = json_decode((string) $request->input('content_sections_json'), true);
        $product->content_sections = ContentTemplate::cleanSections($raw);
        $product->save();
    }

    /** AJAX: upload one section image, return its stored URL (used by the builder). */
    public function uploadSectionImage(Request $request)
    {
        $request->validate(['image' => ['required', 'image', 'max:8192']]);

        $path = app(ImageOptimizer::class)->storeWebp($request->file('image'), 'sections', 1600, 82);

        return response()->json(['url' => Storage::disk('public')->url($path)]);
    }

    /**
     * AJAX: upload one story-section video (dropped on, or chosen for, a
     * section's picture box), return its URL. Same formats and cap as the
     * gallery videos; kept beside the section images.
     */
    public function uploadSectionVideo(Request $request)
    {
        $request->validate(['video' => ['required', 'file', 'mimes:mp4,webm,mov,m4v', 'max:51200']]);

        $path = $request->file('video')->store('sections', 'public');

        return response()->json(['url' => Storage::disk('public')->url($path)]);
    }

    /** Save a product's current sections as a reusable content template. */
    public function saveAsTemplate(Request $request, Product $product)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);

        $sections = ContentTemplate::cleanSections(
            json_decode((string) $request->input('content_sections_json'), true)
        );

        if (empty($sections)) {
            return back()->with('error', 'Add at least one section before saving it as a template.');
        }

        ContentTemplate::create(['name' => $data['name'], 'sections' => $sections]);

        return back()->with('success', 'Saved as template “'.$data['name'].'”.');
    }

    /** Clone a product (with images & variants) as a new draft. */
    public function duplicate(Request $request, Product $product)
    {
        $product->load('images', 'variants');

        // `serial` (the admin's Product ID) is UNIQUE, so copying it fails the
        // insert outright — every duplicate attempt was a 500. Leaving it unset
        // lets Product::creating() hand out the next free number instead.
        $copy = $product->replicate(['slug', 'sku', 'views', 'serial']);
        $copy->name = $product->name.' (copy)';
        $copy->slug = Product::uniqueSlug($copy->name);
        $copy->sku = $product->sku ? $product->sku.'-COPY' : null;
        $copy->status = 'draft';
        $copy->is_featured = false;
        $copy->views = 0;
        $copy->saveWithUniqueSerial();

        $photoOf = [];   // the original's photo id => the copy's
        foreach ($product->images as $img) {
            $photoOf[$img->id] = $copy->images()->create([
                'path' => $img->path,
                'alt' => $img->alt,
                'position' => $img->position,
                'is_primary' => $img->is_primary,
            ])->id;
        }
        foreach ($product->variants as $v) {
            $copy->variants()->create([
                'attributes' => $v->attributes,
                'sku' => $v->sku,
                'price' => $v->price,
                'compare_at_price' => $v->compare_at_price,
                'stock_quantity' => $v->stock_quantity,
                'is_preorder' => $v->is_preorder,
                'image_id' => $photoOf[$v->image_id] ?? null,
                'is_active' => $v->is_active,
            ]);
        }

        // The list stays where it is and shows the copy under the original.
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'id' => $copy->id,
                'message' => '“'.$copy->name.'” added as a draft.',
            ]);
        }

        return redirect()->route('admin.products.edit', $copy)->with('success', 'Product duplicated — now editing the copy (saved as draft).');
    }

    /** Inline quick-edit of price, stock and published/draft state from the list. */
    public function quickUpdate(Request $request, Product $product)
    {
        $data = $request->validate([
            'price' => ['nullable', 'numeric', 'min:0'],
            'compare_at_price' => ['nullable', 'numeric', 'min:0'],
            'stock_quantity' => ['nullable', 'integer', 'min:0'],
            'status' => ['nullable', 'in:published,draft'],
            // Set the gallery's primary image without opening the full editor.
            'primary_image_id' => ['nullable', 'integer'],
        ]);

        $wasAvailable = $product->isAvailable();
        $oldPrice = (float) $product->price;

        if (array_key_exists('price', $data) && $data['price'] !== null) {
            $product->price = $data['price'];
        }
        // Read whenever the box was submitted, so emptying it takes the
        // struck-through price off (owner, 2026-09-24). A caller that does not
        // send the field at all — an older page still open in a tab — leaves
        // whatever is stored alone.
        if ($request->has('compare_at_price')) {
            $product->compare_at_price = filled($data['compare_at_price'] ?? null) ? $data['compare_at_price'] : null;
        }
        if (array_key_exists('stock_quantity', $data) && $data['stock_quantity'] !== null) {
            $product->stock_quantity = $data['stock_quantity'];
            if ($product->manage_stock) {
                $product->in_stock = $data['stock_quantity'] > 0;
            }
        }
        if (filled($data['status'] ?? null)) {
            $product->status = $data['status'];
        }
        if (filled($data['primary_image_id'] ?? null)) {
            // Scoped to this product's own gallery: the id arrives from the
            // browser, and an unscoped update would let one product's quick-edit
            // repoint another product's primary image.
            $this->makePrimary($product, (int) $data['primary_image_id']);
        }
        $product->save();
        $product = $product->fresh();
        app(StockAlertService::class)->handleProductChange($product, $wasAvailable, $oldPrice);

        // Saved inline from the product list: hand back the recomputed figures
        // so the row updates in place instead of reloading the whole page
        // (which loses the admin's scroll position, filters and page number).
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'price' => (float) $product->price,
                'compare_at_price' => $product->compare_at_price === null ? null : (float) $product->compare_at_price,
                'stock_quantity' => (int) $product->stock_quantity,
                'in_stock' => (bool) $product->in_stock,
                'status' => $product->status,
                'primary_image' => $product->images()->where('is_primary', true)->first()?->url,
                'margin_percent' => $product->margin_percent,
                'margin_amount' => $product->margin_amount === null ? null : money($product->margin_amount),
                'message' => $product->name.' updated.',
            ]);
        }

        return back()->with('success', $product->name.' updated.');
    }

    /**
     * Quick-save one size/colour of a variable product — from an order's item
     * row, where the owner sees what was ordered and wants to fix its stock or
     * price without opening the full editor (owner, 2026-11-29).
     *
     * The parent's price, compare-at and stock are re-derived exactly as the
     * full editor's save does (lowest variant price, its compare-at when it is a
     * real discount, summed stock), so cards and the catalogue feed stay right.
     */
    public function quickVariantUpdate(Request $request, Product $product, ProductVariant $variant)
    {
        // A simple product can still hold leftover variant rows; re-deriving
        // its price from those would overwrite the price it actually sells at.
        abort_unless($variant->product_id === $product->id && $product->has_variants, 404);

        $data = $request->validate([
            'price' => ['nullable', 'numeric', 'min:0'],
            'compare_at_price' => ['nullable', 'numeric', 'min:0'],
            // Below zero only as far as it already is: a variation on pre-order
            // owes those units, and a price fix must be able to post them back.
            'stock_quantity' => ['nullable', 'integer', 'min:'.min(0, (int) $variant->stock_quantity)],
        ]);

        $wasAvailable = $product->isAvailable();
        $oldPrice = (float) $product->price;

        if (array_key_exists('price', $data) && $data['price'] !== null) {
            $variant->price = $data['price'];
        }
        if ($request->has('compare_at_price')) {
            $variant->compare_at_price = filled($data['compare_at_price'] ?? null) ? $data['compare_at_price'] : null;
        }
        if (array_key_exists('stock_quantity', $data) && $data['stock_quantity'] !== null) {
            $variant->stock_quantity = $data['stock_quantity'];
        }
        $variant->save();

        $variants = $product->variants()->get();
        $priced = $variants->filter(fn ($v) => (float) $v->price > 0)->sortBy(fn ($v) => (float) $v->price);
        $cheapest = $priced->first();
        $product->price = $cheapest ? (float) $cheapest->price : 0;
        $cheapestCompare = (float) ($cheapest?->compare_at_price ?? 0);
        $product->compare_at_price = $cheapestCompare > (float) $product->price ? $cheapestCompare : null;
        $product->manage_stock = true;
        $product->stock_quantity = Product::shelfCount($variants);
        $product->in_stock = $product->stock_quantity > 0;
        $product->save();

        $product = $product->fresh();
        app(StockAlertService::class)->handleProductChange($product, $wasAvailable, $oldPrice);

        $variant = $variant->fresh();
        $payload = [
            'ok' => true,
            'price' => (float) $variant->effective_price,
            'compare_at_price' => $variant->compare_at_price === null ? null : (float) $variant->compare_at_price,
            'stock_quantity' => (int) $variant->stock_quantity,
            'product_stock' => (int) $product->stock_quantity,
            'message' => $product->name.' ('.$variant->label.') updated.',
        ];

        return $request->expectsJson() ? response()->json($payload) : back()->with('success', $payload['message']);
    }

    /**
     * Promote one of a product's own images to primary.
     *
     * Always scoped through the product's relation rather than by image id
     * alone: the id comes from the browser, and an unscoped update would let a
     * request repoint a different product's gallery.
     */
    protected function makePrimary(Product $product, int $imageId): bool
    {
        if (! $product->images()->whereKey($imageId)->exists()) {
            return false;
        }

        $product->images()->update(['is_primary' => false]);
        $product->images()->whereKey($imageId)->update(['is_primary' => true]);

        return true;
    }

    /**
     * Inline quick-edit from the product list: price, stock, append images & video
     * links — all without opening the full product form.
     */
    public function quickMedia(Request $request, Product $product)
    {
        if ($request->has('source_url')) {
            $request->merge(['source_url' => Product::cleanSourceUrl($request->input('source_url'))]);
        }

        $data = $request->validate([
            'source_url' => ['nullable', 'string', 'max:2000', 'url:http,https'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'compare_at_price' => ['nullable', 'numeric', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'transport_cost' => ['nullable', 'numeric', 'min:0'],
            'stock_quantity' => ['nullable', 'integer', 'min:0'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            'tags' => ['nullable', 'string', 'max:255'],
            'colors' => ['nullable', 'string', 'max:255'],
            'upsell_ids' => ['nullable', 'array'],
            'upsell_ids.*' => ['integer', 'exists:products,id'],
            'images' => ['nullable', 'array'],
            'images.*' => ['image', 'max:8192'],
            'video_urls' => ['nullable', 'array'],
            'video_urls.*' => ['nullable', 'string', 'max:255'],
            'video_files' => ['nullable', 'array'],
            'video_files.*' => ['nullable', 'file', 'mimes:mp4,webm,mov,m4v,ogg', 'max:51200'],
            'status' => ['nullable', 'in:published,draft'],
            'primary_image_id' => ['nullable', 'integer'],
        ]);

        if (filled($data['price'] ?? null)) {
            $product->price = $data['price'];
        }
        // Emptying the box takes the struck-through price off again, so the
        // field is read whenever it was submitted rather than only when filled
        // (owner, 2026-09-24). It shows on the storefront only while it is
        // above the selling price and no live offer covers the piece.
        if ($request->has('compare_at_price')) {
            $product->compare_at_price = filled($data['compare_at_price'] ?? null) ? $data['compare_at_price'] : null;
        }
        if ($request->has('cost_price')) {
            $product->cost_price = $data['cost_price'];
        }
        if ($request->has('transport_cost')) {
            $product->transport_cost = $data['transport_cost'];
        }
        if ($request->has('meta_description')) {
            $product->meta_description = $data['meta_description'] ?: null;
        }
        if ($request->has('tags')) {
            $product->tags = $data['tags'] ?: null;
        }
        if ($request->has('source_url')) {
            $product->source_url = $data['source_url'] ?? null;
        }
        if ($request->has('colors')) {
            $product->colors = collect(explode(',', (string) ($data['colors'] ?? '')))
                ->map(fn ($c) => trim($c))->filter()->unique()->values()->all();
        }
        if ($request->has('upsell_ids')) {
            $product->upsell_ids = collect($data['upsell_ids'] ?? [])->map(fn ($i) => (int) $i)
                ->reject(fn ($i) => $i === $product->id)->values()->all();
        }
        if (array_key_exists('stock_quantity', $data) && $data['stock_quantity'] !== null) {
            $product->stock_quantity = $data['stock_quantity'];
            if ($product->manage_stock) {
                $product->in_stock = $data['stock_quantity'] > 0;
            }
        }

        // Append any new video links to the existing gallery videos.
        $newVideos = collect($data['video_urls'] ?? [])->map(fn ($u) => trim((string) $u))->filter()->values();
        if ($newVideos->isNotEmpty()) {
            $product->video_urls = collect($product->video_urls ?? [])->merge($newVideos)->filter()->unique()->values()->all();
        }

        if (filled($data['status'] ?? null)) {
            $product->status = $data['status'];
        }

        $product->save();

        // Append uploaded images & videos to the gallery (reuses the full-form logic).
        $this->syncImages($request, $product);
        $this->syncVideos($request, $product);

        // After syncImages, so a picture uploaded in this same save can be the
        // one chosen as primary.
        if (filled($data['primary_image_id'] ?? null)) {
            $this->makePrimary($product, (int) $data['primary_image_id']);
        }

        $product = $product->fresh();

        // Answered as JSON when the panel saves over fetch, so the admin keeps
        // their filters, page number and scroll position.
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'status' => $product->status,
                'price' => (float) $product->price,
                'compare_at_price' => $product->compare_at_price === null ? null : (float) $product->compare_at_price,
                'stock_quantity' => (int) $product->stock_quantity,
                'primary_image' => $product->images()->where('is_primary', true)->first()?->url,
                'images' => $product->images()->orderBy('position')->get()
                    ->map(fn ($i) => ['id' => $i->id, 'url' => $i->url, 'is_primary' => (bool) $i->is_primary])->all(),
                'margin_percent' => $product->margin_percent,
                'margin_amount' => $product->margin_amount === null ? null : money($product->margin_amount),
                'message' => $product->name.' updated.',
            ]);
        }

        return back()->with('success', $product->name.' updated.');
    }

    /**
     * What to do with a product that has sold out (owner, 6 Oct 2026), asked
     * from the bell and the product's page: take it off the shop, or keep it
     * up and take pre-orders. A model save either way, so the Meta catalogue
     * hears about it (a draft is deleted there; a pre-order stays "in stock").
     */
    public function soldOut(Request $request, Product $product, string $choice)
    {
        if ($choice === 'draft') {
            $product->update(['status' => 'draft']);
            $message = $product->name.' moved to draft — it is off the shop, and its old links now open the shop.';
        } else {
            $product->update(['is_preorder' => true]);
            $message = $product->name.' is taking pre-orders. Add an expected date or a note on its page if you like.';
        }

        AdminAlerts::flush();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message]);
        }

        return back()->with('success', $message);
    }

    /** Bulk actions on selected products. */
    public function bulk(Request $request)
    {
        $data = $request->validate([
            'action' => ['required', 'in:publish,draft,feature,unfeature,bestseller,unbestseller,meta_video_on,meta_video_off,delete,category,prebook,generate_serials,tag_add,tag_remove,tag_replace,restock,purchase_order'],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'category_ids' => ['nullable', 'array', 'required_if:action,category'],
            'category_ids.*' => ['integer', 'exists:categories,id'],
            // Required even for tag_replace: there must be no way to wipe every
            // tag off 200 products by submitting an empty box.
            'tags' => ['nullable', 'string', 'max:255', 'required_if:action,tag_add,tag_remove,tag_replace'],
        ]);

        if ($data['action'] === 'generate_serials') {
            return $this->generateSerials($data['ids']);
        }

        // Reordering (owner, 2026-12-23): put aside for later, or straight onto a new PO.
        if ($data['action'] === 'restock') {
            abort_unless($request->user()->canAccess('restock'), 403);
            $new = RestockItem::add($data['ids']);
            $already = count(array_unique($data['ids'])) - $new;

            return back()->with('success', "$new product(s) added to the restock list.".($already > 0 ? " $already already on it." : ''));
        }
        if ($data['action'] === 'purchase_order') {
            return redirect()->route('admin.purchase-orders.create', ['products' => implode(',', array_unique($data['ids']))]);
        }

        if (str_starts_with($data['action'], 'tag_')) {
            return $this->applyTags($data['ids'], $data['action'], (string) ($data['tags'] ?? ''));
        }

        $catIds = array_values(array_unique(array_map('intval', $data['category_ids'] ?? [])));
        $prebook = $data['action'] === 'prebook' ? Category::where('slug', Category::PREBOOK)->firstOrFail() : null;
        $query = Product::whereIn('id', $data['ids']);
        $count = (clone $query)->count();

        match ($data['action']) {
            // One save per product, not a mass update: a status change has to
            // reach the model observers — the Meta catalogue (a draft is
            // deleted there at once), the assistant's notes and the homepage
            // cache. A mass update skipped them, so bulk-drafted products
            // stayed in Meta's API catalogue.
            'publish' => $query->get()->each->update(['status' => 'published']),
            'draft' => $query->get()->each->update(['status' => 'draft']),
            'feature' => $query->update(['is_featured' => true]),
            'unfeature' => $query->update(['is_featured' => false]),
            'bestseller' => $query->update(['is_bestseller' => true]),
            'unbestseller' => $query->update(['is_bestseller' => false]),
            // One save per product so the Meta observer re-syncs each item:
            // switching off has to send `"video": []` to take the clip out of
            // the catalogue now, not at the next unrelated edit.
            'meta_video_on' => $query->get()->each->update(['meta_video' => true]),
            'meta_video_off' => $query->get()->each->update(['meta_video' => false]),
            'delete' => $query->get()->each->delete(),
            // Onto /pre-book, keeping the categories it has.
            'prebook' => $query->with('categories')->get()->each(function ($p) use ($prebook) {
                if (! $p->category_id) {
                    $p->update(['category_id' => $prebook->id]);
                }
                $p->fileUnder($p->categories->pluck('id')->push($p->category_id, $prebook->id)->unique()->values()->all());
            }),
            // Replace all: set the product's categories to exactly the chosen set,
            // primary = the first selected category.
            'category' => $query->get()->each(function ($p) use ($catIds) {
                $p->update(['category_id' => $catIds[0] ?? null]);
                $p->fileUnder($catIds);
            }),
        };

        $msg = match ($data['action']) {
            'category' => "$count product(s) set to ".count($catIds).' selected category(ies).',
            'prebook' => "$count product(s) added to the Pre-book page. They are pre-orders now and stay off Shop All.",
            'meta_video_on' => "Videos of $count product(s) will be sent to Meta.",
            'meta_video_off' => "Videos of $count product(s) will no longer be sent to Meta. They stay on the website.",
            'delete' => "$count product(s) deleted.",
            default => "$count product(s) updated.",
        };

        return back()->with('success', $msg);
    }

    /** Longest a single tag may be. The column holds 255 characters in all, so
     *  anything longer than this is a pasted sentence, not a tag. */
    protected const MAX_TAG_LENGTH = 40;

    /** Most tags one bulk submit may carry. */
    protected const MAX_TAGS_PER_BULK = 10;

    /**
     * Split a typed tag box into clean tags.
     *
     * Commas, tabs and newlines all separate, so a column pasted out of a
     * spreadsheet works. Inner whitespace is collapsed and the tag trimmed,
     * because CollectionService matches whole tags with LIKE patterns built
     * around "," and ", " only — a stray space silently drops the product out
     * of the collection it was tagged for.
     *
     * Case is preserved but deduped case-insensitively: the live catalogue
     * holds both "Gift" and "gift", the match is case-insensitive by
     * collation, so adding one on top of the other only makes the string
     * longer without changing what it matches.
     *
     * @return array<int, string>
     */
    protected function parseTagInput(string $raw): array
    {
        $seen = [];
        $tags = [];

        foreach (preg_split('/[,\r\n\t]+/', $raw) as $piece) {
            $tag = trim(preg_replace('/\s+/', ' ', (string) $piece));
            if ($tag === '') {
                continue;
            }
            $key = mb_strtolower($tag);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $tags[] = $tag;
        }

        return $tags;
    }

    /**
     * Add, remove or replace tags across the selected products.
     *
     * Writes through the model rather than a mass update, so each product's
     * saved hook still runs. Products whose tag list would not change are
     * skipped, so re-running "add gift" over the same 200 products queues no
     * work at all.
     */
    protected function applyTags(array $ids, string $mode, string $raw)
    {
        $tags = $this->parseTagInput($raw);

        if (empty($tags)) {
            return back()->with('error', 'Type at least one tag first, e.g. gift.');
        }

        if (count($tags) > self::MAX_TAGS_PER_BULK) {
            return back()->with('error', 'Too many tags at once — '.self::MAX_TAGS_PER_BULK.' is the limit.');
        }

        foreach ($tags as $tag) {
            if (mb_strlen($tag) > self::MAX_TAG_LENGTH) {
                return back()->with('error', 'Tag "'.Str::limit($tag, 30).'" is too long (max '.self::MAX_TAG_LENGTH.' characters).');
            }
        }

        $lower = array_map('mb_strtolower', $tags);
        $changed = 0;
        $unchanged = 0;
        $tooLong = [];

        foreach (Product::whereIn('id', $ids)->get() as $product) {
            $existing = $product->tag_list;
            $existingLower = array_map('mb_strtolower', $existing);

            $next = match ($mode) {
                'tag_replace' => $tags,
                'tag_remove' => array_values(array_filter(
                    $existing,
                    fn ($t) => ! in_array(mb_strtolower($t), $lower, true)
                )),
                default => array_merge($existing, array_values(array_filter(
                    $tags,
                    fn ($t) => ! in_array(mb_strtolower($t), $existingLower, true)
                ))),
            };

            // ", " is one of the two separators CollectionService recognises,
            // so everything written here is matched by a `tag is X` rule.
            $value = implode(', ', $next) ?: null;

            if ($value === ($product->tags ?: null)) {
                $unchanged++;

                continue;
            }

            // MySQL runs strict, so an over-long string throws rather than
            // truncating. Skipping and naming the product beats a 500 that
            // leaves half the selection tagged and half not.
            if ($value !== null && mb_strlen($value) > 255) {
                $tooLong[] = $product->name;

                continue;
            }

            $product->update(['tags' => $value]);
            $changed++;
        }

        $verb = match ($mode) {
            'tag_replace' => 'replaced on',
            'tag_remove' => 'removed from',
            default => 'added to',
        };

        $redirect = back()->with('success', count($tags).' tag(s) '.$verb.' '.$changed.' product(s)'
            .($unchanged ? ', '.$unchanged.' already correct.' : '.'));

        if ($tooLong) {
            $redirect->with('warning', count($tooLong).' product(s) skipped — their tag list would pass 255 characters: '
                .Str::limit(implode(', ', $tooLong), 160));
        }

        return $redirect;
    }

    /** Delete several selected images of a product at once. */
    public function bulkDeleteImages(Request $request, Product $product)
    {
        $data = $request->validate([
            'image_ids' => ['required', 'array', 'min:1'],
            'image_ids.*' => ['integer'],
        ]);

        $images = $product->images()->whereIn('id', $data['image_ids'])->get();
        foreach ($images as $image) {
            $image->delete();
            // A duplicated product shares its photos with the original.
            MediaUsage::deleteIfUnused($image->path);
        }

        // Make sure the product still has a primary image.
        if (! $product->images()->where('is_primary', true)->exists()) {
            $product->images()->orderBy('position')->first()?->update(['is_primary' => true]);
        }

        return back()->with('success', $images->count().' image(s) removed.');
    }

    public function deleteImage(Request $request, ProductImage $image)
    {
        $productId = $image->product_id;
        $wasPrimary = (bool) $image->is_primary;

        $image->delete();
        // A duplicated product shares its photos with the original.
        MediaUsage::deleteIfUnused($image->path);

        // A gallery with no primary shows nothing on the storefront, so the
        // next image inherits the star when the primary one is deleted.
        $promoted = null;
        if ($wasPrimary) {
            $promoted = ProductImage::where('product_id', $productId)->orderBy('position')->first();
            $promoted?->update(['is_primary' => true]);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'deleted' => $image->getKey(),
                'primary_id' => $promoted?->getKey(),
                'message' => 'Image removed.',
            ]);
        }

        return back()->with('success', 'Image removed.');
    }

    public function setPrimaryImage(Request $request, ProductImage $image)
    {
        ProductImage::where('product_id', $image->product_id)->update(['is_primary' => false]);
        $image->update(['is_primary' => true]);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'primary_id' => $image->getKey(),
                'url' => $image->url,
                'message' => 'Primary image set.',
            ]);
        }

        return back()->with('success', 'Primary image set.');
    }

    // ── helpers ───────────────────────────────────────────────────────────

    protected function validateData(Request $request, ?Product $product = null): array
    {
        // A pre-order sells past zero, and the form posts the count back as it
        // stands: refusing it would lock the product's page until the stock came.
        $stockFloor = 'min:'.min(0, (int) $product?->stock_quantity, (int) $product?->variants()->min('stock_quantity'));

        if ($request->has('source_url')) {
            $request->merge(['source_url' => Product::cleanSourceUrl($request->input('source_url'))]);
        }

        $validated = $request->validate([
            'source_url' => ['nullable', 'string', 'max:2000', 'url:http,https'],
            'name' => ['required', 'string', 'max:200'],
            'slug' => ['nullable', 'string', 'max:200'],
            // Admin-managed display ID. The unique check must include trashed
            // products — they still hold their number in the DB unique index.
            'serial' => ['nullable', 'integer', 'min:1',
                Rule::unique('products', 'serial')->ignore($product?->id)],
            'sku' => ['nullable', 'string', 'max:80'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', 'exists:categories,id'],
            ...PdpPoints::rules(),
            'short_description' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string'],
            'product_type' => ['nullable', 'in:simple,variable'],
            'price' => ['nullable', 'numeric', 'min:0', 'required_if:product_type,simple'],
            'compare_at_price' => ['nullable', 'numeric', 'min:0'],
            'attributes' => ['nullable', 'array'],
            'attributes.*.name' => ['nullable', 'string', 'max:60'],
            'attributes.*.values' => ['nullable', 'string', 'max:300'],
            'variants' => ['nullable', 'array'],
            'variants.*.attrs' => ['nullable', 'array'],
            'variants.*.price' => ['nullable', 'numeric', 'min:0'],
            'variants.*.stock' => ['nullable', 'integer', $stockFloor],
            'variants.*.sku' => ['nullable', 'string', 'max:80'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'transport_cost' => ['nullable', 'numeric', 'min:0'],
            'is_preorder' => ['nullable', 'boolean'],
            'preorder_release_date' => ['nullable', 'date'],
            'preorder_note' => ['nullable', 'string', 'max:200'],
            'manage_stock' => ['nullable', 'boolean'],
            'stock_quantity' => ['nullable', 'integer', $stockFloor],
            'status' => ['required', 'in:draft,published'],
            'tags' => ['nullable', 'string', 'max:255'],
            'colors' => ['nullable', 'string', 'max:255'],
            'warranty' => ['nullable', 'string', 'max:60'],
            'custom_label' => ['nullable', 'string', 'max:60'],
            'custom_value' => ['nullable', 'string', 'max:255'],
            'custom_show' => ['nullable', 'boolean'],
            'custom_fields' => ['nullable', 'array'],
            'custom_fields.*.label' => ['nullable', 'string', 'max:60'],
            'custom_fields.*.value' => ['nullable', 'string', 'max:255'],
            'custom_fields.*.show' => ['nullable'],
            'is_featured' => ['nullable', 'boolean'],
            'is_bestseller' => ['nullable', 'boolean'],
            'video_urls' => ['nullable', 'array'],
            'video_urls.*' => ['nullable', 'string', 'max:255'],
            'video_files' => ['nullable', 'array'],
            'video_files.*' => ['nullable', 'file', 'mimes:mp4,webm,mov,m4v,ogg', 'max:51200'],
            // "Send videos to Meta" (hidden 0 + checkbox 1). Left alone when a
            // request doesn't carry it, so other saves can't switch it off.
            'meta_video' => ['nullable', 'boolean'],
            'meta_title' => ['nullable', 'string', 'max:200'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            'quantity_offers' => ['nullable', 'array'],
            // 1 = applies to every order of this product, no bundle needed.
            'quantity_offers.*.min_qty' => ['nullable', 'integer', 'min:1', 'max:999'],
            'quantity_offers.*.type' => ['nullable', 'in:'.implode(',', Product::OFFER_TYPES)],
            'quantity_offers.*.value' => ['nullable', 'numeric', 'min:0.01', 'max:9999999'],
            'quantity_offers.*.title' => ['nullable', 'string', 'max:60'],
            'quantity_offers.*.badge' => ['nullable', 'string', 'max:24'],
            'quantity_offers.*.highlight' => ['nullable'],
            'quantity_offers.*.preorder_only' => ['nullable'],
            'upsell_ids' => ['nullable', 'array'],
            'upsell_ids.*' => ['integer', 'exists:products,id'],
            'cross_sell_ids' => ['nullable', 'array'],
            'cross_sell_ids.*' => ['integer', 'exists:products,id'],
        ]);

        $validated['manage_stock'] = $request->boolean('manage_stock');
        $validated['is_featured'] = $request->boolean('is_featured');
        $validated['is_bestseller'] = $request->boolean('is_bestseller');
        $validated['is_preorder'] = $request->boolean('is_preorder');
        $validated['custom_show'] = $request->boolean('custom_show');
        if ($request->has('meta_video')) {
            $validated['meta_video'] = $request->boolean('meta_video');
        }
        $validated['stock_quantity'] = $validated['stock_quantity'] ?? 0;

        // Colours: comma-separated string → clean unique array (stored as JSON).
        $validated['colors'] = collect(explode(',', (string) ($validated['colors'] ?? '')))
            ->map(fn ($c) => trim($c))->filter()->unique()->values()->all();

        // Gallery video references (YouTube/Vimeo URLs + previously-stored file paths).
        $validated['video_urls'] = collect($validated['video_urls'] ?? [])
            ->map(fn ($u) => trim((string) $u))->filter()->values()->all();
        unset($validated['video_files']); // handled separately (uploads)

        // Normalise the repeatable custom fields: keep only complete rows.
        $validated['custom_fields'] = collect($validated['custom_fields'] ?? [])
            ->map(fn ($f) => [
                'label' => trim((string) ($f['label'] ?? '')),
                'value' => trim((string) ($f['value'] ?? '')),
                'show' => filled($f['show'] ?? null),
            ])
            ->filter(fn ($f) => $f['label'] !== '' && $f['value'] !== '')
            ->values()->all();

        // The form edits every custom field as one reorderable list, the old
        // single "primary" field included (it is loaded as the first row). So
        // once the list is saved, the legacy columns are emptied — otherwise
        // customFieldList() would show that field twice, and always first.
        if (! $request->has('custom_label')) {
            $validated['custom_label'] = null;
            $validated['custom_value'] = null;
            $validated['custom_show'] = false;
        }

        // ── Product type: simple vs variable ────────────────────────────────
        $isVariable = ($request->input('product_type') === 'variable');
        $validated['has_variants'] = $isVariable;

        if ($isVariable) {
            // Attribute definitions → options json: [{name, values:[]}]
            $validated['options'] = collect($request->input('attributes', []))
                ->map(fn ($a) => [
                    'name' => trim((string) ($a['name'] ?? '')),
                    'values' => collect(explode(',', (string) ($a['values'] ?? '')))->map(fn ($v) => trim($v))->filter()->values()->all(),
                ])
                ->filter(fn ($a) => $a['name'] !== '' && ! empty($a['values']))
                ->values()->all();

            // Price = lowest variation price (for cards, sorting, "from" display).
            $variantRows = collect($request->input('variants', []));
            $prices = $variantRows->map(fn ($v) => (float) ($v['price'] ?? 0))->filter(fn ($p) => $p > 0);
            $validated['price'] = $prices->min() ?? 0;
            // Compare-at for cards = cheapest variant's original price (if it's a real discount).
            $cheapest = $variantRows->filter(fn ($v) => (float) ($v['price'] ?? 0) > 0)
                ->sortBy(fn ($v) => (float) $v['price'])->first();
            $cheapestCompare = (float) ($cheapest['compare'] ?? 0);
            $validated['compare_at_price'] = $cheapestCompare > ($validated['price'] ?? 0) ? $cheapestCompare : null;
            $validated['manage_stock'] = true;
            $validated['stock_quantity'] = collect($request->input('variants', []))->sum(fn ($v) => max(0, (int) ($v['stock'] ?? 0)));
            $validated['in_stock'] = $validated['stock_quantity'] > 0;
        } else {
            $validated['options'] = null;
            $validated['in_stock'] = ! $validated['manage_stock'] || $validated['stock_quantity'] > 0;
        }

        // Normalise quantity offers: keep only complete rows, sorted by min_qty.
        // Only one tier may carry the "highlight" flag — it's the hero card.
        $highlighted = false;
        $validated['quantity_offers'] = collect($validated['quantity_offers'] ?? [])
            ->filter(fn ($t) => filled($t['min_qty'] ?? null) && filled($t['value'] ?? null))
            ->map(function ($t) use (&$highlighted) {
                $mine = ! $highlighted && ! empty($t['highlight']);
                $highlighted = $highlighted || $mine;

                return [
                    'min_qty' => max(1, (int) $t['min_qty']),
                    'type' => in_array($t['type'] ?? null, Product::OFFER_TYPES, true) ? $t['type'] : 'percent',
                    'value' => (float) $t['value'],
                    'title' => trim((string) ($t['title'] ?? '')),
                    'badge' => trim((string) ($t['badge'] ?? '')),
                    'highlight' => $mine,
                    'preorder_only' => ! empty($t['preorder_only']),
                ];
            })
            ->sortBy('min_qty')->values()->all();

        $validated['upsell_ids'] = array_values(array_unique(array_map('intval', $validated['upsell_ids'] ?? [])));
        $validated['cross_sell_ids'] = array_values(array_unique(array_map('intval', $validated['cross_sell_ids'] ?? [])));

        // Primary category = the chosen primary, else the first ticked category.
        $catIds = array_values(array_unique(array_map('intval', $validated['category_ids'] ?? [])));
        if (empty($validated['category_id']) && ! empty($catIds)) {
            $validated['category_id'] = $catIds[0];
        }
        // Make sure the primary is part of the set.
        if (! empty($validated['category_id']) && ! in_array((int) $validated['category_id'], $catIds, true)) {
            $catIds[] = (int) $validated['category_id'];
        }
        $validated['_category_ids'] = $catIds;          // consumed by syncCategories
        unset($validated['category_ids']);

        // Only the full form carries the "why buy" editor; anything else leaves the list alone.
        unset($validated['pdp_points'], $validated['pdp_points_custom']);
        if ($request->has('pdp_points_custom')) {
            $validated['pdp_points'] = PdpPoints::fromRequest($request->only('pdp_points', 'pdp_points_custom'));
        }

        // Slug: sanitise whatever was typed into a clean, unique slug so editing it
        // never fails on odd characters or a collision with another product.
        if (blank($validated['slug'] ?? null)) {
            unset($validated['slug']);                  // let the model auto-generate
        } else {
            $validated['slug'] = Product::uniqueSlug($validated['slug'], $product?->id);
        }

        return $validated;
    }

    /** Sync the many-to-many categories pivot from validated data. */
    protected function syncCategories(array $data, Product $product): void
    {
        $product->fileUnder($data['_category_ids'] ?? []);
    }

    /** Apply a drag-reordered image sequence (posted as image_order[] of ids). */
    protected function applyImageOrder(Request $request, Product $product): void
    {
        $order = collect($request->input('image_order', []))->map(fn ($id) => (int) $id)->filter();
        if ($order->isEmpty()) {
            return;
        }

        $owned = $product->images()->pluck('id')->all();
        $position = 0;
        foreach ($order as $id) {
            if (in_array($id, $owned, true)) {
                ProductImage::where('id', $id)->update(['position' => $position++]);
            }
        }
    }

    /** Store uploaded MP4/WebM gallery videos and append their paths to video_urls. */
    protected function syncVideos(Request $request, Product $product): void
    {
        if (! $request->hasFile('video_files')) {
            return;
        }

        $urls = collect($product->video_urls ?? []);
        foreach ($request->file('video_files') as $file) {
            if ($file && $file->isValid()) {
                $urls->push($file->store('product-videos', 'public'));
            }
        }
        $product->update(['video_urls' => $urls->filter()->values()->all()]);
    }

    protected function syncImages(Request $request, Product $product): void
    {
        // Paths from device uploads and from media-library / remote picks.
        $paths = [];

        if ($request->hasFile('images')) {
            $optimizer = app(ImageOptimizer::class);
            $watermark = app(WatermarkService::class);
            $autoStamp = ! empty($watermark->settings()['auto_products']) && $watermark->isReady();
            foreach ($request->file('images') as $file) {
                $stored = $optimizer->storeWebp($file, 'products');
                if ($autoStamp) {
                    $watermark->applyToPath($stored);   // only new device uploads, not library picks
                }
                // Card-sized srcset variant, cut AFTER any watermark so the
                // small copy carries the same stamp as the original.
                $optimizer->variant($stored, 450);
                // And the middle size. Without it a new product's photo had
                // only the 450 and the full original to offer, so the homepage
                // band and a phone's product page took the original: 277 KB
                // where 60 KB would do (review of 27 Dec 2026).
                $optimizer->variant($stored, 900);
                $paths[] = $stored;
            }
        }

        foreach ((array) $request->input('image_urls', []) as $url) {
            $url = trim((string) $url);
            if ($url === '') {
                continue;
            }
            // Reuse an existing library file in place; download+optimise a remote one.
            $paths[] = public_url_to_path($url) ?: app(ImageOptimizer::class)->storeWebpFromUrl($url, 'products');
        }

        if (empty($paths)) {
            return;
        }

        $hasPrimary = $product->images()->where('is_primary', true)->exists();
        $position = (int) $product->images()->max('position');

        foreach ($paths as $path) {
            $product->images()->create([
                'path' => $path,
                'alt' => $product->name,
                'position' => ++$position,
                'is_primary' => ! $hasPrimary,
            ]);
            $hasPrimary = true;
        }
    }

    /**
     * Variants posted as variants[] = ['attrs' => ['Size' => '7'], 'sku', 'price', 'stock'].
     *
     * Matched to the saved ones by their attributes and updated in place, so a
     * variant keeps its id across saves. They used to be deleted and recreated
     * on every save (16 Dec 2026 review): fixing a typo on a ring then made
     * every "Size 7" in a shopper's bag "no longer available" at Place order,
     * blanked variant_id on past order lines (a cancellation then restocked
     * the parent, not the size), and gave Meta new prod-X-var-Y ids.
     */
    protected function syncVariants(Request $request, Product $product): void
    {
        // Simple product → no variants.
        if ($request->input('product_type') !== 'variable') {
            $product->variants()->delete();

            return;
        }

        $rows = collect($request->input('variants', []))
            ->filter(fn ($row) => ! empty($row['attrs']) && is_array($row['attrs']));

        $key = function ($attrs): string {
            $a = collect((array) $attrs)->map(fn ($v) => trim((string) $v))->filter(fn ($v) => $v !== '')->all();
            ksort($a);

            return json_encode($a, JSON_UNESCAPED_UNICODE);
        };
        // Saved variants by combination; a duplicate combination keeps its first.
        $existing = $product->variants()->orderBy('id')->get()->groupBy(fn ($v) => $key($v->getAttribute('attributes')));

        // Per-variant images must belong to this product's gallery.
        $validImageIds = $product->images()->pluck('id')->flip();
        $kept = [];

        foreach ($rows as $row) {
            $attrs = collect($row['attrs'])->map(fn ($v) => (string) $v)->filter(fn ($v) => $v !== '')->all();
            if (empty($attrs)) {
                continue;
            }
            $imageId = (int) ($row['image_id'] ?? 0);
            $values = [
                'attributes' => $attrs,                                   // {"Size":"7","Color":"Gold"}
                'sku' => $row['sku'] ?? null,
                'price' => filled($row['price'] ?? null) ? (float) $row['price'] : null,
                'compare_at_price' => filled($row['compare'] ?? null) ? (float) $row['compare'] : null,
                'stock_quantity' => (int) ($row['stock'] ?? 0),
                'is_preorder' => ! empty($row['preorder']),
                'image_id' => $validImageIds->has($imageId) ? $imageId : null,
                'is_active' => true,
            ];

            $match = ($existing->get($key($attrs)) ?? collect())->first(fn ($v) => ! in_array($v->id, $kept, true));
            if ($match) {
                $match->update($values);
                $kept[] = $match->id;
            } else {
                $kept[] = $product->variants()->create($values)->id;
            }
        }

        // Only the combinations taken off the form go.
        $product->variants()->whereNotIn('id', $kept)->delete();
    }
}
