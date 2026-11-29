@extends('layouts.admin')
@section('title', 'Thank-you card')
@section('heading', 'Thank-you card')

@section('content')
<div class="max-w-3xl">
    <p class="text-sm text-ink-700/70 mb-4">
        The folded card in every parcel: 4 × 3.5 inch on 300 gsm art paper, six to an A4 sheet, folded down the
        middle. The <strong>left</strong> half carries your website, Facebook page, a care line and QR codes that open
        the order’s review page. The <strong>right</strong> half says “Dear <em>first name</em>,” and one of the quotes
        below, picked at random for each order. A gift order prints the buyer’s own message instead.
        <a href="{{ route('admin.orders.cards') }}" target="_blank" class="text-gold-700 underline">Preview / print</a>
    </p>

    <form action="{{ route('admin.orders.card-templates.save') }}" method="POST"
          x-data="{ rows: {{ Js::from(array_values(old('quotes', $quotes))) }} }">
        @csrf

        <div class="card p-5 mb-4">
            <h2 class="font-semibold text-sm mb-1">Quotes</h2>
            <p class="text-xs text-ink-700/60 mb-3">
                Bangla and English can sit together — put each language on its own line and each gets its own typeface.
                Two or three short lines fit best; around 120 characters is the comfortable limit.
            </p>
            <template x-for="(r, i) in rows" :key="i">
                <div class="flex items-start gap-2 mb-2">
                    <textarea :name="`quotes[${i}]`" x-model="rows[i]" rows="2" maxlength="300"
                              class="input text-sm flex-1" placeholder="ছোট্ট একটা উপহার, অনেকখানি ভালোবাসা।&#10;A little sparkle, made just for you."></textarea>
                    <span class="text-[11px] text-ink-700/45 w-10 pt-2 text-right" x-text="rows[i].length"></span>
                    <button type="button" @click="rows.splice(i, 1)" x-show="rows.length > 1"
                            class="text-red-500 text-lg px-2 pt-1" title="Remove">&times;</button>
                </div>
            </template>
            <button type="button" @click="rows.push('')" class="btn-outline py-1.5 text-xs">+ Add quote</button>
        </div>

        <div class="card p-5 mb-4 space-y-4">
            <h2 class="font-semibold text-sm">Left half</h2>
            <div>
                <label class="label" for="card-website">Website</label>
                <input id="card-website" name="website" value="{{ old('website', $website) }}" maxlength="60"
                       class="input" placeholder="{{ $websiteDefault }}">
            </div>
            <div>
                <label class="label" for="card-facebook">Facebook page, as printed</label>
                <input id="card-facebook" name="facebook" value="{{ old('facebook', $facebook) }}" maxlength="80"
                       class="input" placeholder="{{ $facebookDefault ?: 'facebook.com/yourpage' }}">
                <p class="text-[11px] text-ink-700/50 mt-1">Leave it empty to use the page in your footer settings. Keep it short — it prints at 6.5 pt.</p>
            </div>
            <div>
                <label class="label" for="card-care">Care line</label>
                <textarea id="card-care" name="care" rows="2" maxlength="200" class="input text-sm">{{ old('care', $care) }}</textarea>
                <p class="text-[11px] text-ink-700/50 mt-1">One or two short sentences. Leave it empty to leave it off.</p>
            </div>
        </div>

        <div class="card p-5 mb-4">
            <h2 class="font-semibold text-sm mb-3">Right half</h2>
            <label class="label" for="card-signoff">Sign-off under the quote</label>
            <input id="card-signoff" name="signoff" value="{{ old('signoff', $signoff) }}" maxlength="60" class="input">
        </div>

        <button class="btn-primary">Save card</button>
    </form>
</div>
@endsection
