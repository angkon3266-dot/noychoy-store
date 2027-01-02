<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Support\MediaUsage;
use App\Support\Storefront\PdpPoints;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function index()
    {
        // Build a parent → children tree so the list reads logically.
        $top = Category::with(['children' => fn ($q) => $q->orderBy('position')->orderBy('name')])
            ->whereNull('parent_id')->orderBy('position')->orderBy('name')->get();

        $categories = collect();
        foreach ($top as $parent) {
            $categories->push($parent);
            foreach ($parent->children as $child) {
                $categories->push($child);
            }
        }
        // Safety net: include any category not captured above (e.g. orphaned child).
        $captured = $categories->pluck('id')->all();
        Category::with('parent')->whereNotIn('id', $captured)->orderBy('name')->get()
            ->each(fn ($c) => $categories->push($c));

        $parents = $top;

        return view('admin.categories.index', [
            'categories' => $categories,
            'parents' => $parents,
            'productCounts' => Category::productCounts(),
        ]);
    }

    public function create()
    {
        return view('admin.categories.form', [
            'category' => new Category(['is_active' => true]),
            'parents' => Category::whereNull('parent_id')->orderBy('name')->get(),
        ]);
    }

    public function edit(Category $category)
    {
        // Possible parents: every other category that isn't this one or a descendant.
        $invalid = $this->descendantIds($category)->push($category->id);

        // Its own shopper filters (CollectionFilters), as on a collection.
        $filters = app(\App\Services\CollectionFilters::class);

        return view('admin.categories.form', [
            'category' => $category,
            'parents' => Category::whereNotIn('id', $invalid)->orderBy('name')->get(),
            'filterFacets' => $filters->settings($category, $filters->index($category->shopQuery())),
            'filtersEnabled' => $filters->active($category),
            'filterPageUrl' => $category->pageUrl(),
            // "Show these first": picked from the pieces on its page.
            'showFirst' => \App\Support\ShowFirstPicker::props(
                $category,
                $category->shopQuery()->with('primaryImage')->orderBy('products.name')->get(['products.id', 'products.name', 'products.sku']),
            ),
        ]);
    }

    public function store(Request $request, \App\Services\ImageOptimizer $optimizer)
    {
        $data = $this->validateData($request);
        if ($path = resolve_media($request, 'image', 'categories')) {
            $data['image'] = $path;
        }
        Category::create($data);

        return redirect()->route('admin.categories.index')->with('success', 'Category created.');
    }

    public function update(Request $request, Category $category, \App\Services\ImageOptimizer $optimizer)
    {
        $data = $this->validateData($request, $category);

        // Prevent moving a category under itself or one of its own descendants.
        if (! empty($data['parent_id']) && $this->descendantIds($category)->push($category->id)->contains((int) $data['parent_id'])) {
            return back()->withInput()->withErrors(['parent_id' => 'A category cannot be placed under itself or its own sub-category.']);
        }

        $previous = $category->image;
        if ($path = resolve_media($request, 'image', 'categories')) {
            $data['image'] = $path;
        } elseif ($request->boolean('remove_image') || $request->boolean('image_cleared')) {
            $data['image'] = null;
        }

        $category->update($data);

        // The old picture may be a library pick another page still shows.
        if ($previous !== $category->image) {
            MediaUsage::deleteIfUnused($previous);
        }

        return redirect()->route('admin.categories.index')->with('success', 'Category updated.');
    }

    /** Move a category up/down among its siblings (same parent). */
    public function move(Request $request, Category $category)
    {
        $direction = $request->input('direction') === 'up' ? -1 : 1;

        $siblings = Category::where('parent_id', $category->parent_id)
            ->orderBy('position')->orderBy('name')->get()->values()->all();

        $i = collect($siblings)->search(fn ($c) => $c->id === $category->id);
        $j = $i + $direction;

        if ($i !== false && $j >= 0 && $j < count($siblings)) {
            [$siblings[$i], $siblings[$j]] = [$siblings[$j], $siblings[$i]];
            foreach ($siblings as $k => $c) {
                $c->update(['position' => $k]);
            }
        }

        return back()->with('success', 'Order updated.');
    }

    public function destroy(Category $category)
    {
        if ($category->isPrebook()) {
            return back()->with('error', 'Pre-book cannot be deleted: its page address is printed on your thank-you card. Untick "Active" to hide it.');
        }

        $category->delete();

        return redirect()->route('admin.categories.index')->with('success', 'Category deleted.');
    }

    /** IDs of all descendants (children, grandchildren…) of a category. */
    protected function descendantIds(Category $category): \Illuminate\Support\Collection
    {
        $ids = collect();
        foreach ($category->children as $child) {
            $ids->push($child->id);
            $ids = $ids->merge($this->descendantIds($child));
        }

        return $ids;
    }

    protected function validateData(Request $request, ?Category $category = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'parent_id' => ['nullable', 'exists:categories,id'],
            'description' => ['nullable', 'string', 'max:500'],
            'position' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'is_preorder' => ['nullable', 'boolean'],
            'hide_from_shop' => ['nullable', 'boolean'],
            'image' => ['nullable', 'image', 'max:4096'],
            'google_category' => ['nullable', 'string', 'max:120'],
            'meta_title' => ['nullable', 'string', 'max:200'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            ...PdpPoints::rules(),
            'filters_json' => ['nullable', 'string', 'max:30000'],
        ]);

        // The "Shopper filters" card (edit page only). Read only when it
        // arrived intact, so the quick-add form or a failed script cannot wipe it.
        $filters = json_decode((string) $request->input('filters_json', ''), true);
        unset($data['filters_json']);
        if (is_array($filters)) {
            $data['filters'] = app(\App\Services\CollectionFilters::class)->sanitise($filters);
        }
        // The "Show these first" card (edit page only), read the same way.
        $first = \App\Support\ShowFirstPicker::fromRequest($request, Category::class);
        if ($first['present']) {
            $data['first_product_ids'] = $first['ids'];
        }
        $data['is_active'] = $request->boolean('is_active');
        $data['is_preorder'] = $request->boolean('is_preorder');
        $data['hide_from_shop'] = $request->boolean('hide_from_shop');
        $data['position'] = $data['position'] ?? 0;
        // The quick-add form on the list page has no google_category field, and
        // validated() leaves absent keys out — so never index these directly.
        $data['google_category'] = ($data['google_category'] ?? null) ?: null;
        $data['parent_id'] = ($data['parent_id'] ?? null) ?: null;
        unset($data['image']); // handled by caller

        // Only the full form carries the editor; anything else leaves the list alone.
        unset($data['pdp_points'], $data['pdp_points_custom']);
        if ($request->has('pdp_points_custom')) {
            $data['pdp_points'] = PdpPoints::fromRequest($request->only('pdp_points', 'pdp_points_custom'));
        }

        return $data;
    }
}
