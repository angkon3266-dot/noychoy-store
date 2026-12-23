{{-- Shared by the two tabs of Waiting for approval: held and held-rejected. --}}
<style>
    .ho { max-width: 46rem; }
    .ho-intro { display:flex; align-items:center; gap:.75rem; flex-wrap:wrap; margin-bottom:1rem; }
    .ho-count { display:inline-flex; align-items:center; gap:.5rem; font-weight:600; font-size:.95rem; }
    .ho-count b { display:inline-grid; place-items:center; min-width:1.75rem; height:1.75rem; padding:0 .45rem; border-radius:999px; background:var(--color-gold-600); color:#fff; font-size:.8rem; }
    .ho-rule { font-size:.75rem; color:color-mix(in srgb, var(--color-ink-700) 70%, transparent); background:#fff; border:1px solid var(--color-ink-100); border-radius:999px; padding:.3rem .7rem; }
    .ho-help summary { cursor:pointer; font-size:.75rem; color:var(--color-gold-700); text-decoration:underline; text-underline-offset:2px; list-style:none; }
    .ho-help summary::-webkit-details-marker { display:none; }
    .ho-help p { margin-top:.5rem; font-size:.8rem; line-height:1.5; color:color-mix(in srgb, var(--color-ink-700) 75%, transparent); }

    .ho-card { background:#fff; border:1px solid var(--color-ink-100); border-radius:1.1rem; overflow:hidden; margin-bottom:1.25rem; box-shadow:0 1px 3px rgb(0 0 0 / .05); }
    .ho-head { display:flex; align-items:center; gap:1rem; padding:1rem 1.1rem; }
    .ho-head.red   { background:linear-gradient(135deg, #fdf1ee, #fff 70%); }
    .ho-head.amber { background:linear-gradient(135deg, #fdf6e7, #fff 70%); }
    .ho-head.green { background:linear-gradient(135deg, #eef5ec, #fff 70%); }
    .ho-head.ink   { background:linear-gradient(135deg, var(--color-ink-50), #fff 70%); }
    .ho-ring { position:relative; width:4.75rem; height:4.75rem; flex:none; }
    .ho-ring svg { width:100%; height:100%; transform:rotate(-90deg); }
    .ho-ring > span { position:absolute; inset:0; display:grid; place-items:center; font-weight:700; font-size:.82rem; text-align:center; line-height:1.1; }
    .ho-ring small { display:block; font-size:.5rem; font-weight:500; opacity:.6; }
    .ho-verdict { min-width:0; flex:1; }
    .ho-pill { display:inline-block; font-size:.68rem; font-weight:700; letter-spacing:.04em; text-transform:uppercase; padding:.15rem .55rem; border-radius:999px; }
    .ho-pill.red   { background:#f9e0d9; color:#853827; }
    .ho-pill.amber { background:#fbebc6; color:#7a4b06; }
    .ho-pill.green { background:#e0e9db; color:#2f4a2b; }
    .ho-pill.ink   { background:var(--color-ink-100); color:var(--color-ink-700); }
    .ho-reason { margin-top:.3rem; font-size:.85rem; font-weight:600; color:var(--color-ink-900); line-height:1.3; }
    .ho-meta { margin-top:.15rem; font-size:.72rem; color:color-mix(in srgb, var(--color-ink-700) 60%, transparent); }
    .ho-total { text-align:right; flex:none; }
    .ho-total b { display:block; font-size:1.15rem; }
    .ho-total span { font-size:.72rem; color:color-mix(in srgb, var(--color-ink-700) 60%, transparent); }

    .ho-stats { display:grid; grid-template-columns:repeat(3,1fr); gap:.5rem; padding:0 1.1rem 1rem; }
    .ho-stat { border-radius:.75rem; padding:.55rem .5rem; text-align:center; background:var(--color-ink-50); }
    .ho-stat b { display:block; font-size:1.05rem; }
    .ho-stat span { font-size:.68rem; color:color-mix(in srgb, var(--color-ink-700) 60%, transparent); }
    .ho-stat.ok { background:#eef5ec; } .ho-stat.ok b { color:#3c5e36; }
    .ho-stat.bad { background:#fdf1ee; } .ho-stat.bad b { color:#a04530; }

    .ho-sec { border-top:1px solid var(--color-ink-100); padding:.9rem 1.1rem; }
    .ho-label { font-size:.68rem; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:color-mix(in srgb, var(--color-ink-700) 55%, transparent); margin-bottom:.55rem; display:flex; justify-content:space-between; gap:.5rem; }
    .ho-label em { font-style:normal; font-weight:500; letter-spacing:0; text-transform:none; }
    .ho-who { font-weight:600; font-size:1rem; }
    .ho-addr { font-size:.8rem; color:color-mix(in srgb, var(--color-ink-700) 75%, transparent); margin-top:.15rem; line-height:1.4; }
    .ho-chip { display:inline-block; font-size:.68rem; font-weight:600; padding:.1rem .5rem; border-radius:999px; background:var(--color-gold-100); color:var(--color-gold-800); margin-left:.25rem; white-space:nowrap; }
    .ho-note { margin-top:.5rem; font-size:.8rem; background:var(--color-gold-50); border:1px solid var(--color-gold-200); border-radius:.6rem; padding:.45rem .65rem; }
    .ho-contact { display:grid; grid-template-columns:1fr 1fr; gap:.5rem; margin-top:.75rem; }
    .ho-btn { display:inline-flex; align-items:center; justify-content:center; gap:.45rem; border-radius:.7rem; padding:.7rem .75rem; font-size:.9rem; font-weight:600; color:#fff; text-decoration:none; transition:filter .15s; }
    .ho-btn:hover { filter:brightness(.93); }
    .ho-btn svg { width:1.1rem; height:1.1rem; flex:none; }
    .ho-call { background:#2563eb; }
    .ho-wa { background:#16a34a; }

    .ho-courier { display:flex; flex-direction:column; gap:.6rem; }
    .ho-crow { display:grid; grid-template-columns:minmax(0,1fr) auto; gap:.2rem .75rem; align-items:center; }
    .ho-cname { display:flex; align-items:center; gap:.4rem; font-size:.82rem; font-weight:600; min-width:0; }
    .ho-cname img { width:1.1rem; height:1.1rem; border-radius:.25rem; object-fit:contain; }
    .ho-cname span { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .ho-cnum { font-size:.75rem; text-align:right; white-space:nowrap; color:color-mix(in srgb, var(--color-ink-700) 70%, transparent); }
    .ho-cnum b { color:var(--color-ink-900); }
    .ho-bar { grid-column:1 / -1; height:.45rem; border-radius:999px; background:#f0c4b7; overflow:hidden; }
    .ho-bar i { display:block; height:100%; background:#5c8552; border-radius:999px; }
    .ho-empty { font-size:.8rem; color:color-mix(in srgb, var(--color-ink-700) 60%, transparent); }
    .ho-stale { font-size:.72rem; color:#7a4b06; background:#fdf6e7; border:1px solid #f3dba5; border-radius:.5rem; padding:.35rem .6rem; margin-bottom:.6rem; }

    .ho-reports { background:#fdf1ee; border:1px solid #f0c4b7; border-radius:.75rem; padding:.7rem .8rem; }
    .ho-reports p.t { font-weight:700; font-size:.82rem; color:#853827; }
    .ho-reports li { font-size:.75rem; color:#6b2d20; margin-top:.45rem; }

    .ho-past { display:flex; flex-direction:column; gap:.35rem; }
    .ho-prow { display:flex; align-items:center; gap:.5rem; font-size:.8rem; }
    .ho-prow a { color:var(--color-gold-700); font-weight:600; text-decoration:none; }
    .ho-prow time { color:color-mix(in srgb, var(--color-ink-700) 55%, transparent); font-size:.72rem; }
    .ho-prow .amt { margin-left:auto; }
    .ho-st { font-size:.65rem; font-weight:700; padding:.08rem .45rem; border-radius:999px; background:var(--color-ink-100); color:var(--color-ink-700); white-space:nowrap; }
    .ho-st.delivered, .ho-st.partially_delivered { background:#e0e9db; color:#2f4a2b; }
    .ho-st.cancelled, .ho-st.returned { background:#f9e0d9; color:#853827; }
    .ho-flag { margin-top:.4rem; font-size:.75rem; font-weight:600; color:#853827; }

    .ho-items { display:flex; flex-direction:column; gap:.5rem; }
    .ho-item { display:flex; align-items:center; gap:.65rem; font-size:.85rem; }
    .ho-item img { width:2.75rem; height:2.75rem; border-radius:.55rem; object-fit:cover; background:var(--color-ink-50); flex:none; }
    .ho-item span { min-width:0; flex:1; line-height:1.3; }
    .ho-item b { flex:none; font-weight:600; }

    .ho-actions { display:grid; grid-template-columns:1fr 1.6fr; gap:.6rem; padding:.9rem 1.1rem 1.1rem; background:var(--color-ink-50); border-top:1px solid var(--color-ink-100); }
    .ho-actions form { display:contents; }
    .ho-reject, .ho-approve { border-radius:.75rem; padding:.85rem .75rem; font-size:.95rem; font-weight:700; cursor:pointer; transition:filter .15s; }
    .ho-reject { background:#fff; border:1.5px solid #f0c4b7; color:#a04530; }
    .ho-approve { background:var(--color-gold-600); border:1.5px solid var(--color-gold-600); color:#fff; }
    .ho-reject:hover, .ho-approve:hover { filter:brightness(.95); }

    .ho-none { text-align:center; padding:2.5rem 1rem; background:#fff; border:1px dashed var(--color-ink-200); border-radius:1.1rem; margin-bottom:1.25rem; }
    .ho-none b { display:block; font-size:1rem; margin-top:.4rem; }
    .ho-none p { font-size:.8rem; color:color-mix(in srgb, var(--color-ink-700) 60%, transparent); margin-top:.2rem; }

    .ho-fold { background:#fff; border:1px solid var(--color-ink-100); border-radius:1.1rem; margin-top:1rem; }
    .ho-fold > summary { cursor:pointer; padding:1rem 1.1rem; font-weight:600; font-size:.9rem; display:flex; justify-content:space-between; align-items:center; gap:.5rem; list-style:none; }
    .ho-fold > summary::-webkit-details-marker { display:none; }
    .ho-fold > summary::after { content:'▾'; font-size:.8rem; opacity:.5; transition:transform .15s; }
    .ho-fold[open] > summary::after { transform:rotate(180deg); }
    .ho-fold > summary em { font-style:normal; font-weight:400; font-size:.72rem; color:color-mix(in srgb, var(--color-ink-700) 60%, transparent); margin-left:auto; }
    .ho-fold-body { padding:0 1.1rem 1.1rem; }

    .ho-dec { display:flex; align-items:center; gap:.6rem; padding:.65rem 0; border-top:1px solid var(--color-ink-100); font-size:.8rem; }
    .ho-dec:first-child { border-top:0; }
    .ho-dec .who { min-width:0; flex:1; }
    .ho-dec .who small { display:block; font-size:.7rem; color:color-mix(in srgb, var(--color-ink-700) 55%, transparent); overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .ho-dec .out { text-align:right; flex:none; font-size:.72rem; color:color-mix(in srgb, var(--color-ink-700) 55%, transparent); }
    .ho-dec .out b { display:block; font-size:.75rem; }
    .ho-dec .out b.approved { color:#3c5e36; } .ho-dec .out b.rejected { color:#a04530; }

    .ho-tabs { display:flex; gap:.4rem; margin-bottom:1rem; padding:.3rem; background:var(--color-ink-50); border:1px solid var(--color-ink-100); border-radius:.9rem; }
    .ho-tabs a { flex:1; text-align:center; padding:.6rem .5rem; border-radius:.65rem; font-size:.85rem; font-weight:600; color:var(--color-ink-700); text-decoration:none; }
    .ho-tabs a[aria-current] { background:#fff; color:var(--color-ink-900); box-shadow:0 1px 3px rgb(0 0 0 / .1); }
    .ho-tabs span { font-weight:500; opacity:.6; margin-left:.2rem; }
    .ho-search { display:flex; gap:.5rem; margin-bottom:1rem; }
    .ho-search input { flex:1; min-width:0; }
    .ho-warn { margin-top:.6rem; font-size:.8rem; line-height:1.4; color:#7a4b06; background:#fdf6e7; border:1px solid #f3dba5; border-radius:.6rem; padding:.5rem .7rem; }
    .ho-warn a { font-weight:600; text-decoration:underline; }
    .ho-actions.one { grid-template-columns:1fr; }
</style>
