@extends('layouts.admin')
@section('title', 'Text size')
@section('heading', 'Text size')

@section('flash')
    @include('admin.partials.form-errors')
@endsection

@section('content')
@php
    // One row of the table: a phone size and a computer size, each a slider
    // with the number beside it. $px is what 100% means, where we know it.
    $row = function (string $name, array $value, ?array $px = null) {
        return ['name' => $name, 'phone' => (int) old($name.'.phone', $value['phone']), 'desktop' => (int) old($name.'.desktop', $value['desktop']), 'px' => $px];
    };
@endphp
<form action="{{ route('admin.appearance.text-size.update') }}" method="POST" class="space-y-6 pb-10 max-w-5xl">
    @csrf

    <div class="card p-6">
        <h2 class="font-semibold">How this works</h2>
        <p class="text-sm text-ink-700/70 mt-1.5 max-w-3xl">
            100% is the size the shop was designed with. Move a slider up to make that text bigger, down to make it smaller.
            Each line has one size for phones and one for computers. The three levels multiply: the whole site, then the page, then the item itself.
            So "whole site 105%" with "Buy now button 110%" makes that button about 115%.
        </p>
    </div>

    {{-- Whole site + fit to the phone --}}
    <div class="card p-6 space-y-5">
        <h2 class="font-semibold">Whole site</h2>
        @include('admin.appearance._text-size-row', ['r' => $row('site', $s['site']), 'label' => 'All text, everywhere', 'help' => 'The quickest way to make the whole shop easier to read.'])

        <div class="border-t border-ink-100 pt-5">
            <label class="label" for="ts-fit">Fit text to the phone's screen width</label>
            <select id="ts-fit" name="fit" class="input sm:w-96">
                @foreach(['off' => 'Off: the same size on every phone', 'gentle' => 'Gentle: a little smaller on narrow phones, a little bigger on wide ones', 'normal' => 'Normal', 'strong' => 'Strong: the biggest difference between small and large phones'] as $value => $name)
                    <option value="{{ $value }}" @selected(old('fit', $s['fit']) === $value)>{{ $name }}</option>
                @endforeach
            </select>
            <p class="text-xs text-ink-700/60 mt-1.5 max-w-3xl">
                When this is on, every text on the shop adjusts by itself to the phone it is opened on: buttons, titles, prices and headings included.
                A small phone (narrower than 375px) gets slightly smaller text so nothing is cut off, and a large phone (410px and wider) gets slightly bigger text. Computers are not affected.
            </p>
        </div>
    </div>

    {{-- Pages --}}
    <div class="card p-6">
        <h2 class="font-semibold">Page by page</h2>
        <p class="text-xs text-ink-700/60 mt-1 mb-5">Change one kind of page without touching the others. Each page can also use its own font.</p>
        <div class="divide-y divide-ink-100">
            @foreach($pages as $key => [$label, $help])
                <div class="py-4 first:pt-0 last:pb-0">
                    @include('admin.appearance._text-size-row', ['r' => $row("pages.$key", $s['pages'][$key]), 'label' => $label, 'help' => $help])
                    @if($key !== 'chrome')
                        <div class="mt-3 sm:w-96">
                            <label class="text-xs font-medium text-ink-700/70" for="ts-font-{{ $key }}">Font on this page</label>
                            <select id="ts-font-{{ $key }}" name="pages[{{ $key }}][font]" class="input mt-1">
                                @foreach($fonts as $value => $name)
                                    <option value="{{ $value }}" @selected(old("pages.$key.font", $s['pages'][$key]['font']) === $value)>{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @else
                        <input type="hidden" name="pages[{{ $key }}][font]" value="default">
                    @endif
                </div>
            @endforeach
        </div>
        <p class="text-xs text-ink-700/60 mt-5">The two brand fonts, and the font of the menu, are chosen in <a class="underline" href="{{ route('admin.appearance') }}#find=Fonts">Appearance</a>.</p>
    </div>

    {{-- Named items --}}
    <div class="card p-6">
        <h2 class="font-semibold">Buttons, titles and prices</h2>
        <p class="text-xs text-ink-700/60 mt-1 mb-5">The words customers read first. The small grey number is the real size on screen with your setting.</p>
        <div class="divide-y divide-ink-100">
            @foreach($elements as $key => [$label, $help, $selector, $phonePx, $desktopPx])
                <div class="py-4 first:pt-0 last:pb-0">
                    @include('admin.appearance._text-size-row', ['r' => $row("elements.$key", $s['elements'][$key], $phonePx ? [$phonePx, $desktopPx] : null), 'label' => $label, 'help' => $help])
                </div>
            @endforeach
        </div>
    </div>

    <div class="flex flex-wrap items-center gap-3">
        <button type="submit" class="btn-primary">Save text sizes</button>
        <button type="submit" name="reset" value="1" class="text-sm text-ink-700/70 underline underline-offset-4 hover:text-ink-900"
                onclick="return confirm('Put every text size back to 100% and every page back to its usual font?')">Reset everything to 100%</button>
    </div>
</form>
@endsection
