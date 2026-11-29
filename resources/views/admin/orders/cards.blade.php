<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Thank-you cards</title>
    @php
        // The folded card (owner, 2026-11-29): 4 × 3.5 in flat = 101.6 × 88.9 mm,
        // folded down the middle into two 50.8 mm panels. Two across and three
        // down fill an A4 sheet (203.2 × 266.7 of 210 × 297 mm), cards butted so
        // one cut serves two edges.
        $W = 101.6; $H = 88.9;
        $x0 = round((210 - 2 * $W) / 2, 2);   // 3.4
        $y0 = round((297 - 3 * $H) / 2, 2);   // 15.15
        $cutsX = [$x0, $x0 + $W, $x0 + 2 * $W];
        $foldsX = [$x0 + $W / 2, $x0 + $W * 1.5];
        $card = \App\Support\ThankYouCard::class;
    @endphp
    @if($fontCss !== '')
        <style>{!! $fontCss !!}</style>
    @endif
    <style>
        /*
         * The look (2026-11-29 redesign): white stock, one ink and one muted
         * gold, generous margins, everything on the centre line of its panel.
         * Three type voices only — a script for the name, a book serif for the
         * words that matter, a small tracked sans for the practical lines —
         * plus Tiro Bangla wherever the text is Bangla.
         */
        * { box-sizing: border-box; margin: 0; padding: 0; }
        :root {
            --f-sans: 'Montserrat', 'Helvetica Neue', Arial, sans-serif;
            --f-serif: 'Cormorant Garamond', Garamond, Georgia, serif;
            --f-script: 'Great Vibes', 'Segoe Script', 'Brush Script MT', cursive;
            --f-bn: 'Tiro Bangla', 'Noto Serif Bengali', 'Nirmala UI', 'Vrinda', serif;
            --f-bn-script: 'Galada', 'Tiro Bangla', 'Nirmala UI', serif;
            --ink: #1a1a1c; --soft: #5e5850; --gold: #a8854f; --hair: #dccfb8;
        }
        body { background: #e9e7e3; color: var(--ink); font-family: var(--f-sans); -webkit-print-color-adjust: exact; print-color-adjust: exact; }

        .toolbar { padding: 12px 16px; background: #fff; border-bottom: 1px solid #ddd; position: sticky; top: 0; z-index: 5;
                   display: flex; align-items: center; gap: 12px; flex-wrap: wrap; font: 13px Arial, Helvetica, sans-serif; }
        .toolbar button { background: #9a6c2e; color: #fff; border: 0; padding: 8px 18px; border-radius: 6px; font-size: 14px; cursor: pointer; }
        .toolbar button.ghost { background: #eee; color: #333; }
        .toolbar button[disabled] { opacity: .5; cursor: default; }
        .toolbar a { color: #555; }
        .toolbar label { color: #555; display: flex; align-items: center; gap: 6px; }
        .toolbar .count { color: #777; margin-left: auto; }
        .hint { font: 12px Arial, Helvetica, sans-serif; color: #777; text-align: center; margin: 10px; }

        .page { position: relative; width: 210mm; height: 297mm; margin: 12px auto; background: #fff; overflow: hidden;
                box-shadow: 0 2px 12px rgba(0,0,0,.12); }
        .mark { position: absolute; width: .15mm; height: 7mm; background: #8a8a8a; }
        .mark.fold { background: none; border-left: .15mm dashed #8a8a8a; width: 0; }

        .card { position: absolute; width: {{ $W }}mm; height: {{ $H }}mm; display: flex; }
        .guides .card { outline: .1mm solid #cfcac2; outline-offset: -.05mm; }
        /* The fold, printed: a hairline down the middle to crease along. */
        .card .fold { position: absolute; left: 50.8mm; top: 0; bottom: 0; border-left: .1mm solid var(--hair); }
        .panel { width: 50.8mm; height: 100%; position: relative; display: flex; flex-direction: column; align-items: center; text-align: center; }

        .label { font: 600 5.2pt/1 var(--f-sans); letter-spacing: .3em; text-transform: uppercase; color: var(--gold); padding-left: .3em; }
        .orn { display: flex; align-items: center; gap: 1.6mm; margin: 3mm 0 2.6mm; }
        .orn::before, .orn::after { content: ''; width: 7mm; border-top: .12mm solid var(--hair); }
        .orn i { width: 1.1mm; height: 1.1mm; background: var(--gold); transform: rotate(45deg); }

        /* Left: the house */
        .left { padding: 6.5mm 4.6mm 5mm; }
        .logo { max-height: 9.5mm; max-width: 30mm; object-fit: contain; display: block; }
        .brand { font: 600 12pt/1 var(--f-serif); letter-spacing: .2em; text-transform: uppercase; padding-left: .2em; }
        .site { margin-top: 2.2mm; font: 500 5.8pt/1 var(--f-sans); letter-spacing: .26em; text-transform: uppercase; color: var(--soft); padding-left: .26em; }
        .fb { margin-top: 1.4mm; font: 500 5.8pt/1.2 var(--f-sans); color: var(--soft); display: flex; align-items: center; gap: .9mm; }
        .fb svg { width: 2.3mm; height: 2.3mm; flex: none; }
        .care { margin-top: 1.8mm; list-style: none; text-align: left; max-width: 38mm; }
        .care li { position: relative; padding-left: 2.6mm; font: 500 5.8pt/1.38 var(--f-sans); color: var(--soft); }
        .care li + li { margin-top: .5mm; }
        .care li::before { content: ''; position: absolute; left: .2mm; top: .55em; width: .9mm; height: .9mm; background: var(--gold); transform: rotate(45deg); }
        .care.bn li { font: 6.8pt/1.45 var(--f-bn); }
        .review { margin-top: auto; padding-top: 2.6mm; display: flex; flex-direction: column; align-items: center; }
        .qr { margin-top: 1.8mm; padding: 1.1mm; border: .12mm solid var(--hair); border-radius: 1mm; }
        .qr svg { width: 19mm; height: 19mm; display: block; }
        .review .bn { margin-top: 1.6mm; font: 6.5pt/1.3 var(--f-bn); color: var(--soft); }
        .ref { position: absolute; left: 2.4mm; bottom: 1.8mm; font: 500 4.8pt/1 var(--f-sans); color: #b8b2a8; letter-spacing: .06em; }

        /* Right: the note */
        .right { padding: 8.5mm 5.5mm 5.5mm; }
        .note { flex: 1; display: flex; flex-direction: column; justify-content: center; align-items: center; width: 100%; }
        .dear { font: 17pt/1.05 var(--f-script); color: var(--ink); }
        .dear.bn { font: 14pt/1.3 var(--f-bn-script); }
        .qmark { font: 600 24pt/.5 var(--f-serif); color: var(--gold); margin-top: 4.2mm; height: 3.4mm; }
        .quote { margin-top: 1.2mm; max-width: 38.5mm; }
        .quote p { text-wrap: balance; }
        .quote p + p { margin-top: 1.4mm; }
        .quote .en { font: italic 500 11.5pt/1.28 var(--f-serif); color: var(--ink); }
        .quote .bn { font: 10.5pt/1.55 var(--f-bn); color: var(--ink); }
        .quote.long .en { font-size: 10pt; } .quote.long .bn { font-size: 9.3pt; }
        .quote.xlong .en { font-size: 8.6pt; } .quote.xlong .bn { font-size: 8pt; }
        .sign { margin-top: 3.2mm; font: 500 7.5pt/1 var(--f-serif); letter-spacing: .08em; color: var(--gold); }
        .gift { width: 100%; margin-top: 3mm; padding: 2.1mm 2.4mm 2.3mm; border: .15mm solid var(--gold); border-radius: 1.4mm; }
        .gift b { display: block; font: 600 8.4pt/1.3 var(--f-bn); color: var(--gold); }
        .gift p { margin-top: .8mm; font: 6.8pt/1.5 var(--f-bn); color: var(--soft); }

        /* Screen-only editing tools */
        .tools { position: absolute; top: 1.2mm; right: 1.2mm; display: flex; gap: 1mm; opacity: 0; transition: opacity .15s; }
        .card:hover .tools, .card.editing .tools { opacity: 1; }
        .tools button { font: 11px Arial, sans-serif; border: 1px solid #ddd; background: #fff; color: #444; border-radius: 4px; padding: 2px 6px; cursor: pointer; }
        .edit-box { position: absolute; inset: 7mm 3mm 22mm; font: 12px/1.4 Arial, sans-serif; padding: 6px; border: 1px solid #c9ad74; border-radius: 4px; resize: none; background: #fffdf6; z-index: 2; }
        .card.edited .right::after { content: 'edited'; position: absolute; left: 2mm; top: 1.4mm; font: 6.5pt Arial, sans-serif; color: #c0a165; }

        @media print {
            @page { size: A4; margin: 0; }
            body { background: #fff; }
            .toolbar, .hint, .tools, .edit-box { display: none !important; }
            .page { margin: 0; box-shadow: none; break-after: page; page-break-after: always; }
            .page:last-of-type { break-after: auto; page-break-after: auto; }
            .card.edited .right::after { display: none; }
        }
    </style>
</head>
<body class="guides">
<div class="toolbar">
    <button onclick="window.print()">🖨 Print</button>
    <button class="ghost" id="save" disabled>Save messages</button>
    <label><input type="checkbox" id="guides" checked> Cut lines</label>
    <a href="{{ route('admin.orders.card-templates') }}">Quotes &amp; card text</a>
    <span class="count">{{ $cards->count() }} card{{ $cards->count() === 1 ? '' : 's' }} · 4 × 3.5 in, folded · 6 per A4 · print at 100% (“Actual size”)</span>
</div>

@if($skipped > 0)
    <p class="hint" style="color:#9a6c2e;">
        {{ $skipped }} selected order{{ $skipped === 1 ? '' : 's' }} skipped — cards print for orders being <strong>processed</strong> only.
    </p>
@endif

<p class="hint">Hover a card to pick another quote or write one for that customer, then “Save messages”. Clear a message to go back to a random quote.
    Cut on the solid marks; fold along the fine line down the middle of each card.</p>

@forelse($cards->chunk(6) as $sheet)
    <div class="page">
        @foreach($cutsX as $x)
            <span class="mark" style="left: {{ $x - .075 }}mm; top: 6mm"></span>
            <span class="mark" style="left: {{ $x - .075 }}mm; top: 284mm"></span>
        @endforeach
        @foreach($foldsX as $x)
            <span class="mark fold" style="left: {{ $x - .075 }}mm; top: 6mm"></span>
            <span class="mark fold" style="left: {{ $x - .075 }}mm; top: 284mm"></span>
        @endforeach

        @foreach($sheet->values() as $i => $c)
            @php
                $order = $c['order'];
                $len = mb_strlen($c['quote']);
                $size = $len > 130 ? 'xlong' : ($len > 70 ? 'long' : '');
            @endphp
            <div class="card {{ $c['custom'] ? 'edited' : '' }}" data-order="{{ $order->id }}"
                 data-quote-index="{{ $c['quoteIndex'] }}"
                 style="left: {{ $x0 + ($i % 2) * $W }}mm; top: {{ $y0 + intdiv($i, 2) * $H }}mm"
                 title="{{ $order->order_number }} · {{ $order->customer_name }}">
                <span class="fold"></span>

                <div class="panel left">
                    @if($logo)
                        <img class="logo" src="{{ $logo }}" alt="{{ store_name() }}">
                    @else
                        <div class="brand">{{ store_name() }}</div>
                    @endif
                    <div class="site">{{ $website }}</div>
                    @if($facebook !== '')
                        <div class="fb">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="12" fill="#1a1a1c"/><path fill="#fff" d="M13.2 19.5v-6.3h2.1l.3-2.5h-2.4V9.2c0-.7.2-1.2 1.2-1.2h1.3V5.8c-.2 0-1-.1-1.9-.1-1.9 0-3.2 1.2-3.2 3.3v1.8H8.5v2.5h2.1v6.3h2.6Z"/></svg>
                            <span>{{ $facebook }}</span>
                        </div>
                    @endif

                    @if($carePoints !== [])
                        <div class="orn"><i></i></div>
                        <div class="label">Care</div>
                        <ul class="care {{ $card::isBangla(implode(' ', $carePoints)) ? 'bn' : '' }}">
                            @foreach($carePoints as $point)
                                <li>{{ $point }}</li>
                            @endforeach
                        </ul>
                    @endif

                    <div class="review">
                        <div class="label">Scan to review</div>
                        <div class="qr">{!! $c['qr']['svg'] !!}</div>
                        <div class="bn">আপনার মতামত জানাতে স্ক্যান করুন</div>
                    </div>
                    <span class="ref">No. {{ $order->order_number }}</span>
                </div>

                <div class="panel right">
                    <div class="note">
                        @if($c['name'] !== '')
                            @if($card::isBangla($c['name']))
                                <div class="dear bn">প্রিয় {{ $c['name'] }},</div>
                            @else
                                <div class="dear">Dear {{ $c['name'] }},</div>
                            @endif
                        @endif
                        <div class="qmark" aria-hidden="true">“</div>
                        <div class="quote {{ $size }}">
                            @foreach($card::lines($c['quote']) as $line)
                                <p class="{{ $line['bn'] ? 'bn' : 'en' }}">{{ $line['text'] }}</p>
                            @endforeach
                        </div>
                        @if($signoff !== '')
                            <div class="sign">{{ $signoff }}</div>
                        @endif
                    </div>
                    @if($c['reward'])
                        <div class="gift">
                            <b>{{ $c['reward']['title'] }}</b>
                            <p>{{ $c['reward']['text'] }}</p>
                        </div>
                    @endif
                    <div class="tools">
                        <button type="button" data-act="next" title="Use the next quote from your list">↻ Quote</button>
                        <button type="button" data-act="edit" title="Write this customer’s message">✎ Edit</button>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@empty
    <p class="hint" style="padding:20mm;">
        No cards to print — thank-you cards are printed for orders in <strong>Processing</strong> or <strong>Booked</strong>.
    </p>
@endforelse

<script>
(function () {
    var quotes = @json(array_values($quotes));
    var saveBtn = document.getElementById('save');
    var dirty = {};

    document.getElementById('guides').addEventListener('change', function (e) {
        document.body.classList.toggle('guides', e.target.checked);
    });

    function refresh() {
        var n = Object.keys(dirty).length;
        saveBtn.disabled = n === 0;
        saveBtn.textContent = n === 0 ? 'Save messages' : 'Save ' + n + ' message(s)';
    }

    function currentText(card) {
        return Array.prototype.map.call(card.querySelectorAll('.quote p'), function (p) { return p.textContent; }).join('\n');
    }

    // Mirrors ThankYouCard::lines() and the .long / .xlong steps in the view.
    function render(card, text) {
        var box = card.querySelector('.quote');
        box.innerHTML = '';
        text.split('\n').map(function (l) { return l.trim(); }).filter(Boolean).forEach(function (line) {
            var p = document.createElement('p');
            p.className = /[ঀ-৿]/.test(line) ? 'bn' : 'en';
            p.textContent = line;
            box.appendChild(p);
        });
        box.classList.toggle('long', text.length > 70 && text.length <= 130);
        box.classList.toggle('xlong', text.length > 130);
    }

    function change(card, text) {
        render(card, text);
        dirty[card.dataset.order] = text;
        card.classList.add('edited');
        refresh();
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.tools button');
        if (!btn) return;
        var card = btn.closest('.card');

        if (btn.dataset.act === 'next' && quotes.length) {
            var i = (parseInt(card.dataset.quoteIndex, 10) + 1) % quotes.length;
            card.dataset.quoteIndex = i;
            change(card, quotes[i]);
            return;
        }

        if (btn.dataset.act === 'edit') {
            if (card.querySelector('.edit-box')) return;
            var ta = document.createElement('textarea');
            ta.className = 'edit-box';
            ta.maxLength = 600;
            ta.value = currentText(card);
            card.querySelector('.right').appendChild(ta);
            card.classList.add('editing');
            ta.focus();
            ta.addEventListener('blur', function () {
                var text = ta.value.replace(/\r\n/g, '\n').trim();
                ta.remove();
                card.classList.remove('editing');
                if (text === currentText(card)) return;
                if (text === '') {
                    // Cleared: back to the order's own random quote once saved.
                    dirty[card.dataset.order] = '';
                    card.classList.remove('edited');
                    refresh();
                    return;
                }
                change(card, text);
            });
        }
    });

    saveBtn.addEventListener('click', function () {
        var body = new FormData();
        var sent = Object.keys(dirty);
        sent.forEach(function (id) { body.append('messages[' + id + ']', dirty[id]); });
        saveBtn.disabled = true;
        saveBtn.textContent = 'Saving…';

        fetch(@json(route('admin.orders.cards.messages')), {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' },
            body: body,
        }).then(function (r) { return r.json(); }).then(function (j) {
            if (!j.ok) throw new Error('save');
            // A cleared message falls back to a quote the server picks — reload to show it.
            var cleared = sent.some(function (id) { return dirty[id] === ''; });
            dirty = {};
            saveBtn.textContent = '✓ Saved';
            if (cleared) window.location.reload();
        }).catch(function () {
            saveBtn.textContent = 'Save failed — try again';
            saveBtn.disabled = false;
        });
    });
})();
</script>
</body>
</html>
