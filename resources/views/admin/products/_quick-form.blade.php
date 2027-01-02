{{--
    Quick-edit one product — or one size/colour of it — without leaving the page.

    Used from the order page's item rows and the orders list's "To prepare"
    panel. Saves over fetch, then fires a bubbling `product-saved` event with
    the server's figures so the surrounding stock line can repaint.

    Expects: $product; optional $variant (a ProductVariant of $product).
--}}
@php
    $qVariant = $variant ?? null;
    $qTracks = $qVariant || $product->manage_stock;
    $qStock = $qVariant ? (int) $qVariant->stock_quantity : (int) $product->stock_quantity;
    $qUrl = $qVariant
        ? route('admin.products.variant-quick', [$product, $qVariant])
        : route('admin.products.quick', $product);
@endphp
<form x-data="productQuick({{ Illuminate\Support\Js::from($qUrl) }})" @submit.prevent="save($event.target)"
      class="flex flex-wrap items-end gap-2">
    @csrf @method('PATCH')
    <div>
        <label class="label">Price (৳)</label>
        <input name="price" type="number" step="0.01" min="0" class="input py-1 w-20 text-xs"
               value="{{ $qVariant ? $qVariant->effective_price : $product->price }}">
    </div>
    <div>
        <label class="label">Compare-at</label>
        <input name="compare_at_price" type="number" step="0.01" min="0" class="input py-1 w-20 text-xs" placeholder="None"
               value="{{ $qVariant ? $qVariant->compare_at_price : $product->compare_at_price }}">
    </div>
    <div>
        <label class="label">Stock{{ $qVariant ? ' ('.collect($qVariant->attributes)->implode(' / ').')' : '' }}</label>
        <input name="stock_quantity" type="number" min="{{ min(0, $qStock) }}" class="input py-1 w-16 text-xs"
               value="{{ $qTracks ? $qStock : '' }}" @disabled(! $qTracks) placeholder="∞"
               @if(! $qTracks) title="Stock isn't tracked for this product — turn it on in the editor." @endif>
    </div>
    @unless($qVariant)
        <div>
            <label class="label">Status</label>
            <select name="status" class="input py-1 w-24 text-xs">
                <option value="published" @selected($product->status === 'published')>Published</option>
                <option value="draft" @selected($product->status === 'draft')>Draft</option>
            </select>
        </div>
    @endunless
    <button class="btn-primary text-xs py-1.5" :disabled="busy" x-text="busy ? 'Saving…' : 'Save'">Save</button>
    <span class="text-xs" x-show="message" x-text="message"
          :class="state === 'error' ? 'text-red-600' : 'text-green-700'"></span>
</form>
