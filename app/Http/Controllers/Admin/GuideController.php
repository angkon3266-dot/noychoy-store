<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Guide;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Buying guides on the storefront (/guides). */
class GuideController extends Controller
{
    public function index()
    {
        return view('admin.guides.index', ['guides' => Guide::with('category:id,name')->inOrder()->get()]);
    }

    public function create()
    {
        return $this->form(new Guide(['is_published' => false]));
    }

    public function edit(Guide $guide)
    {
        return $this->form($guide);
    }

    public function store(Request $request)
    {
        $guide = Guide::create($this->validated($request, null));

        return redirect()->route('admin.guides.edit', $guide)->with('success', 'Guide created.');
    }

    public function update(Request $request, Guide $guide)
    {
        $guide->update($this->validated($request, $guide));

        return back()->with('success', 'Guide saved.');
    }

    public function destroy(Guide $guide)
    {
        $guide->delete();

        return redirect()->route('admin.guides.index')->with('success', 'Guide deleted.');
    }

    protected function form(Guide $guide)
    {
        return view('admin.guides.form', [
            'guide' => $guide,
            'categories' => Category::orderBy('name')->get(['id', 'name']),
        ]);
    }

    protected function validated(Request $request, ?Guide $guide): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'slug' => ['nullable', 'string', 'max:150', 'regex:/^[a-z0-9\-]+$/', Rule::unique('guides', 'slug')->ignore($guide?->id)],
            'summary' => ['nullable', 'string', 'max:300'],
            'body' => ['nullable', 'string', 'max:100000'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'position' => ['nullable', 'integer', 'min:0'],
            'meta_title' => ['nullable', 'string', 'max:200'],
            'meta_description' => ['nullable', 'string', 'max:300'],
        ], ['slug.regex' => 'The web address may only use small letters, numbers and dashes.'], ['slug' => 'web address']);

        $data['is_published'] = $request->boolean('is_published');
        $data['position'] = (int) ($data['position'] ?? 0);

        return $data;
    }
}
