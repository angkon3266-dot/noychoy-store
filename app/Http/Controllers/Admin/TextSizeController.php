<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\Storefront\TextSizes;
use Illuminate\Http\Request;

/** Online store → Text size: how big the shop's words are, page by page. */
class TextSizeController extends Controller
{
    public function index()
    {
        return view('admin.appearance.text-size', [
            's' => TextSizes::settings(),
            'pages' => TextSizes::PAGES,
            'elements' => TextSizes::ELEMENTS,
            'fonts' => TextSizes::FONTS,
        ]);
    }

    public function update(Request $request)
    {
        $size = ['nullable', 'integer', 'min:'.TextSizes::MIN, 'max:'.TextSizes::MAX];
        $rules = [
            'site.phone' => $size, 'site.desktop' => $size,
            'fit' => ['nullable', 'in:'.implode(',', array_keys(TextSizes::FIT))],
        ];
        foreach (array_keys(TextSizes::PAGES) as $key) {
            $rules["pages.$key.phone"] = $size;
            $rules["pages.$key.desktop"] = $size;
            $rules["pages.$key.font"] = ['nullable', 'in:'.implode(',', array_keys(TextSizes::FONTS))];
        }
        foreach (array_keys(TextSizes::ELEMENTS) as $key) {
            $rules["elements.$key.phone"] = $size;
            $rules["elements.$key.desktop"] = $size;
        }

        $data = $request->validate($rules, [
            '*.min' => 'A text size can be between '.TextSizes::MIN.'% and '.TextSizes::MAX.'%.',
            '*.max' => 'A text size can be between '.TextSizes::MIN.'% and '.TextSizes::MAX.'%.',
        ]);

        Setting::put(TextSizes::KEY, $request->boolean('reset') ? TextSizes::clean([]) : TextSizes::clean($data));

        return back()->with('success', $request->boolean('reset')
            ? 'Every text size is back to 100%.'
            : 'Text sizes saved. Open the shop on your phone to see them.');
    }
}
