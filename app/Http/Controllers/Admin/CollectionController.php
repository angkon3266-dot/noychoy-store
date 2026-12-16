<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\Meta\SyncCollectionToMeta;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Product;
use App\Services\CollectionFilters;
use App\Services\CollectionService;
use App\Support\CollectionRules;
use App\Support\ShowFirstPicker;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Collections CRUD. Mirrors CategoryController's shape (index / create / edit /
 * store / update / move / destroy + a shared form view), with one addition:
 * `preview` answers the rule builder's live "how many products match?" count
 * before anything is saved, the same way SegmentController does for customers.
 */
class CollectionController extends Controller
{
    public function __construct(protected CollectionService $collections) {}

    public function index()
    {
        $collections = Collection::orderBy('position')->orderBy('name')->get();

        // One count per row. Fine at collection scale (a store has tens, not
        // thousands) and it is the number the admin actually came to see.
        $counts = $collections->mapWithKeys(fn (Collection $c) => [$c->id => $this->collections->count($c)]);

        return view('admin.collections.index', compact('collections', 'counts'));
    }

    public function create()
    {
        return $this->form(new Collection([
            'type' => 'smart',
            'match' => 'all',
            'sort' => 'new',
            'is_active' => true,
            'meta_sync' => true,
            'rules' => [],
        ]));
    }

    public function edit(Collection $collection)
    {
        return $this->form($collection);
    }

    protected function form(Collection $collection)
    {
        // Its own shopper filters: what the owner saved, merged with what the
        // pieces carry today (CollectionFilters::settings). A collection not
        // saved yet has no pieces to read, so the card asks for a save first.
        $filterEngine = app(CollectionFilters::class);
        $filterFacets = $collection->exists
            ? $filterEngine->settings($collection, $filterEngine->index($this->collections->query($collection)))
            : [];

        // What a shopper sees on the page today, each with a Remove button.
        $members = $collection->exists
            ? $this->collections->query($collection)->with('primaryImage')->orderBy('products.name')
                ->get(['products.id', 'products.name', 'products.slug', 'products.sku', 'products.price', 'products.stock_quantity', 'products.manage_stock', 'products.in_stock'])
            : collect();

        return view('admin.collections.form', [
            'filterFacets' => $filterFacets,
            'filtersEnabled' => $filterEngine->active($collection),
            'filterPageUrl' => $collection->exists ? $collection->url() : null,
            'collection' => $collection,
            'fields' => CollectionRules::fields(),
            'operatorLabels' => CollectionRules::operatorLabels(),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            // For "Collection is …" — every other collection, active or not.
            'otherCollections' => Collection::when($collection->exists, fn ($q) => $q->whereKeyNot($collection->id))
                ->orderBy('name')->get(['id', 'name', 'is_active']),
            'pinned' => $collection->exists ? $collection->products()->pluck('products.id')->all() : [],
            'allProducts' => Product::orderBy('name')->get(['id', 'name', 'sku']),
            'matchCount' => $collection->exists ? $this->collections->count($collection) : 0,
            'members' => $members,
            // "Show these first": picked from what is on the page.
            'showFirst' => $collection->exists ? ShowFirstPicker::props($collection, $members) : null,
            // Taken out by hand, so they can be put back.
            'excludedProducts' => $collection->exists && $collection->excludedIds()
                ? Product::whereIn('id', $collection->excludedIds())->with('primaryImage')->orderBy('name')->get(['id', 'name', 'slug', 'sku', 'status'])
                : collect(),
        ]);
    }

    /**
     * Take one piece out. A hand-picked (or pinned) piece is unpicked; in an
     * automatic collection it is also remembered as removed, or the conditions
     * would bring it straight back.
     */
    public function removeProduct(Collection $collection, int $productId)
    {
        $collection->products()->detach($productId);

        if ($collection->isSmart()) {
            $collection->excluded_product_ids = array_values(array_unique([...$collection->excludedIds(), $productId]));
        }

        $this->afterMembershipChange($collection);
        $name = Product::withTrashed()->whereKey($productId)->value('name') ?? 'The product';

        return redirect()->route('admin.collections.edit', $collection)
            ->with('success', "{$name} was taken out of this collection.");
    }

    /** Undo a removal: the conditions decide again whether it belongs. */
    public function restoreProduct(Collection $collection, int $productId)
    {
        $collection->excluded_product_ids = array_values(array_diff($collection->excludedIds(), [$productId])) ?: null;

        $this->afterMembershipChange($collection);
        $name = Product::withTrashed()->whereKey($productId)->value('name') ?? 'The product';

        return redirect()->route('admin.collections.edit', $collection)
            ->with('success', "{$name} was put back. It shows again whenever it matches the conditions.");
    }

    protected function afterMembershipChange(Collection $collection): void
    {
        // Saves the exclusions and, like update(), bumps updated_at: other
        // pages' "Collection" filters cache members by the last change.
        $collection->updated_at = now();
        $collection->save();
        SyncCollectionToMeta::dispatchAfterResponse($collection->id);
        $this->collections->touchDependents($collection);
    }

    public function store(Request $request)
    {
        $collection = Collection::create($this->validateData($request));
        $this->syncPinned($collection, $request);
        SyncCollectionToMeta::dispatchAfterResponse($collection->id);

        // Stay on it: the product list and Remove buttons only exist once saved.
        return redirect()->route('admin.collections.edit', $collection)->with('success', 'Collection created.');
    }

    public function update(Request $request, Collection $collection)
    {
        $collection->update($this->validateData($request, $collection));
        $this->syncPinned($collection, $request);
        // Picking products changes no column, but other pages' "Collection"
        // filters cache this collection's members by its last change.
        $collection->touch();
        SyncCollectionToMeta::dispatchAfterResponse($collection->id);

        $this->collections->touchDependents($collection);

        // Owner, 2026-12-15: stay on the open collection after saving.
        return redirect()->route('admin.collections.edit', $collection)->with('success', 'Collection saved.');
    }

    /** Live match count for the rule builder — nothing is saved. */
    public function preview(Request $request)
    {
        $submitted = (array) $request->input('rules', []);
        $rules = CollectionRules::sanitise($submitted);
        $match = $request->input('match') === 'any' ? 'any' : 'all';

        return response()->json([
            'count' => $this->collections->previewCount($rules, $match, $request->integer('collection_id') ?: null),
            'usable_rules' => count($rules),
            'submitted_rules' => count($submitted),
        ]);
    }

    public function move(Request $request, Collection $collection)
    {
        $delta = $request->input('direction') === 'up' ? -1 : 1;

        $siblings = Collection::orderBy('position')->orderBy('name')->get()->values()->all();
        $i = collect($siblings)->search(fn ($c) => $c->id === $collection->id);
        $j = $i + $delta;

        if ($i !== false && isset($siblings[$j])) {
            [$siblings[$i], $siblings[$j]] = [$siblings[$j], $siblings[$i]];
            foreach ($siblings as $k => $c) {
                $c->update(['position' => $k]);
            }
        }

        return back()->with('success', 'Order updated.');
    }

    public function destroy(Collection $collection)
    {
        // Collections built from this one lose its products: refresh them.
        $this->collections->touchDependents($collection);
        $setId = $collection->meta_product_set_id;
        $collection->delete();
        if ($setId) {
            SyncCollectionToMeta::dispatchAfterResponse(null, $setId);
        }

        return redirect()->route('admin.collections.index')->with('success', 'Collection deleted.');
    }

    protected function syncPinned(Collection $collection, Request $request): void
    {
        $ids = array_values(array_unique(array_map('intval', (array) $request->input('product_ids', []))));

        $collection->products()->sync(
            collect($ids)->mapWithKeys(fn ($id, $i) => [$id => ['position' => $i]])->all()
        );

        // Ticking a removed piece is putting it back.
        if ($collection->excludedIds() && array_intersect($collection->excludedIds(), $ids)) {
            $collection->update(['excluded_product_ids' => array_values(array_diff($collection->excludedIds(), $ids)) ?: null]);
        }
    }

    protected function validateData(Request $request, ?Collection $collection = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'type' => ['required', Rule::in(['smart', 'manual'])],
            'match' => ['required', Rule::in(['all', 'any'])],
            'sort' => ['nullable', Rule::in(['new', 'price_asc', 'price_desc', 'name', 'popular', 'best_selling'])],
            'position' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'show_in_menu' => ['nullable', 'boolean'],
            'meta_sync' => ['nullable', 'boolean'],
            'meta_title' => ['nullable', 'string', 'max:160'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'rules' => ['nullable', 'array'],
            'rules.*.field' => ['required', Rule::in(CollectionRules::fieldKeys())],
            'rules.*.operator' => ['required', Rule::in(CollectionRules::allOperators())],
            'rules.*.value' => ['nullable', 'string', 'max:190'],
            'image' => ['nullable', 'file', 'image', 'max:4096'],
            'product_ids' => ['nullable', 'array'],
            'product_ids.*' => ['integer'],
            'filters_json' => ['nullable', 'string', 'max:30000'],
        ]);

        // The "Shopper filters" card posts its whole state as JSON. Only read
        // when it arrived intact, so a page whose script failed cannot wipe it.
        $filters = json_decode((string) $request->input('filters_json', ''), true);
        if (is_array($filters)) {
            $data['filters'] = app(CollectionFilters::class)->sanitise($filters);
        }
        unset($data['filters_json']);

        // "Show these first" card: only when it arrived intact.
        $first = ShowFirstPicker::fromRequest($request, Collection::class);
        if ($first['present']) {
            $data['first_product_ids'] = $first['ids'];
        }

        $data['is_active'] = $request->boolean('is_active');
        $data['show_in_menu'] = $request->boolean('show_in_menu');
        $data['meta_sync'] = $request->boolean('meta_sync');
        $data['position'] = $data['position'] ?? 0;
        $data['sort'] = $data['sort'] ?? 'new' ?: 'new';

        // Drop malformed rows here rather than at query time, so what the admin
        // sees saved is exactly what the storefront will run.
        $data['rules'] = CollectionRules::sanitise((array) ($data['rules'] ?? []));

        // A collection cannot be built from itself.
        if ($collection?->exists) {
            $data['rules'] = array_values(array_filter($data['rules'],
                fn ($r) => ! ($r['field'] === 'collection' && (int) $r['value'] === $collection->id)));
        }

        // Same contract as CategoryController: `image` is validated as an upload
        // but stripped from the mass-assign array; the resolved path is set below.
        unset($data['image'], $data['product_ids']);

        if ($path = resolve_media($request, 'image', 'collections')) {
            $data['image'] = $path;
        } elseif ($request->boolean('image_cleared')) {
            // The media field's Remove. Never read here before, so a removed
            // cover came back on save. The file is left on disk: it may be a
            // library pick that something else still shows.
            $data['image'] = null;
        }

        return $data;
    }
}
