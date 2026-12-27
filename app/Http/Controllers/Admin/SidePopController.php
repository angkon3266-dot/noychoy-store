<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Collection;
use App\Models\Product;
use App\Models\Setting;
use App\Support\Storefront\SidePop;
use Illuminate\Http\Request;

/** Online store → Side pop-up: what the panel on the edge of the shop shows. */
class SidePopController extends Controller
{
    public function index()
    {
        return view('admin.appearance.side-pop', [
            's' => SidePop::settings(),
            'sources' => SidePop::SOURCES,
            'collections' => Collection::active()->orderBy('name')->get(['id', 'name', 'slug']),
            'products' => Product::published()->with('images')->orderBy('name')->get(['id', 'name'])
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'thumb' => $p->thumbnail ? (image_variant($p->thumbnail) ?: $p->thumbnail) : null])->values(),
            'preview' => SidePop::products(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'label' => ['required', 'string', 'max:24'],
            'title' => ['nullable', 'string', 'max:40'],
            'message' => ['nullable', 'string', 'max:220'],
            'source' => ['required', 'in:'.implode(',', array_keys(SidePop::SOURCES))],
            'collection_id' => ['nullable', 'integer', 'required_if:source,collection'],
            'product_ids' => ['nullable', 'array', 'max:8', 'required_if:source,products'],
            'product_ids.*' => ['integer'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:8'],
            'image' => ['nullable', 'image', 'max:4096'],
            'button_text' => ['nullable', 'string', 'max:40'],
            // A page on this shop, or a full web address.
            'button_link' => ['nullable', 'string', 'max:255', 'regex:/^(\/(?!\/)|https?:\/\/)/i'],
            'side' => ['nullable', 'in:left,right'],
            'peek' => ['nullable', 'boolean'],
            'auto_open' => ['nullable', 'integer', 'min:0', 'max:120'],
        ], [
            'label.required' => 'Write the words on the handle, e.g. "New arrivals".',
            'collection_id.required_if' => 'Choose which collection the pop-up shows.',
            'product_ids.required_if' => 'Pick at least one piece for the pop-up.',
            'product_ids.max' => 'Pick up to 8 pieces for the pop-up.',
            'button_link.regex' => 'The button link must be a page on the shop (starting with /) or a full web address (https://…).',
        ]);

        $current = SidePop::settings();
        $image = resolve_media($request, 'image', 'branding');
        if ($image === null && ! $request->boolean('image_cleared')) {
            $image = $current['image'];
        }

        Setting::put(SidePop::KEY, [
            'enabled' => $request->boolean('enabled'),
            'label' => trim($data['label']),
            'title' => trim((string) ($data['title'] ?? '')),
            'message' => trim((string) ($data['message'] ?? '')),
            'source' => $data['source'],
            'collection_id' => $data['collection_id'] ?? null ? (int) $data['collection_id'] : null,
            'product_ids' => collect($data['product_ids'] ?? [])->map(fn ($i) => (int) $i)->unique()->values()->all(),
            'limit' => (int) ($data['limit'] ?? 4),
            'image' => $image,
            'button_text' => trim((string) ($data['button_text'] ?? '')),
            'button_link' => trim((string) ($data['button_link'] ?? '')),
            'side' => $data['side'] ?? 'left',
            'peek' => $request->boolean('peek'),
            'auto_open' => (int) ($data['auto_open'] ?? 0),
        ]);

        return back()->with('success', 'Side pop-up saved.');
    }
}
