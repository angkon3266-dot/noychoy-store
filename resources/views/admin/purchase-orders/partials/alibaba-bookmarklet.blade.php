{{--
    "Copy to NoyChoy PO" bookmarklet (owner, 2026-12-07). Alibaba answers the
    server with a captcha page, so a pasted link alone can't be read. The
    owner's own browser sees the real product: on an Alibaba product page this
    bookmark reads its data (name, USD price tiers, main image, link) and
    copies it as one line starting "NOYCHOY-PO:". Pasting that line on the PO
    form fills a product row (poForm.onPaste).
--}}
@php
    $bookmarkletJs = <<<'JS'
(function () {
    var say = function (msg, ok) {
        var el = document.createElement('div');
        el.textContent = msg;
        el.style.cssText = 'position:fixed;z-index:2147483647;top:16px;left:50%;transform:translateX(-50%);padding:12px 18px;border-radius:10px;font:600 14px/1.4 system-ui,sans-serif;color:#fff;box-shadow:0 6px 24px rgba(0,0,0,.25);background:' + (ok ? '#7a5326' : '#b42318');
        document.body.appendChild(el);
        setTimeout(function () { el.remove(); }, 4000);
    };
    var p = window.detailData && window.detailData.globalData && window.detailData.globalData.product;
    if (!p) { say('Open an Alibaba product page first, then click this bookmark.', false); return; }
    var pr = p.price || {};
    var tiers = (pr.productLadderPrices || []).map(function (t) {
        return { min: Number(t.min) || 1, max: Number(t.max) || -1, price: Number(t.dollarPrice != null ? t.dollarPrice : t.price) || 0 };
    }).filter(function (t) { return t.price > 0; });
    var price = tiers.length ? tiers[0].price : null;
    if (price == null) { var m = String(pr.formatLadderPrice || '').replace(/,/g, '').match(/\d+(\.\d+)?/); price = m ? Number(m[0]) : null; }
    var media = (p.mediaItems || []).filter(function (x) { return x.type === 'image' && x.imageUrl; })[0];
    var og = document.querySelector('meta[property="og:image"]');
    var data = {
        v: 1,
        name: p.subject || document.title,
        link: location.origin + location.pathname,
        image: (media && (media.imageUrl.big || media.imageUrl.small)) || (og && og.content) || '',
        price: price,
        tiers: tiers
    };
    var text = 'NOYCHOY-PO:' + JSON.stringify(data);
    var fallback = function () { window.prompt('Copy this line, then paste it on the purchase order:', text); };
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(function () {
            say('Copied for NoyChoy. Go to the purchase order and press Ctrl+V.', true);
        }, fallback);
    } else { fallback(); }
})();
JS;
    // Percent-encoded: a bookmark URL is decoded before it runs, and the
    // code's own % and # would otherwise be mangled.
    $bookmarklet = 'javascript:'.rawurlencode(preg_replace('/\s*\n\s*/', ' ', trim($bookmarkletJs)));
@endphp
<details class="mt-3 rounded-md border border-dashed border-ink-200 px-3 py-2 text-xs text-ink-700/70">
    <summary class="cursor-pointer text-gold-700">Fill from Alibaba (name, price, image) in one click</summary>
    <ol class="mt-2 ml-4 list-decimal space-y-1">
        <li>Once: drag this button to your browser's bookmarks bar:
            <a href="{{ $bookmarklet }}" onclick="event.preventDefault()" draggable="true"
               class="ml-1 inline-flex items-center rounded-full bg-gold-50 border border-gold-400 px-2.5 py-0.5 font-semibold text-gold-700"
               title="Drag me to your bookmarks bar">Copy to NoyChoy PO</a>
        </li>
        <li>On any Alibaba product page, click that bookmark. It copies the product.</li>
        <li>Come back here and press <strong>Ctrl+V</strong>: a new product row is filled with the name, link, image and the price for its quantity. Paste into a row's link box to fill that row instead.</li>
    </ol>
</details>
