<style>
    .adm-side { --side-bg:#fff; --side-line:#e9eaf0; --side-text:#111827; --side-soft:#8a8f9c; --side-hover:#f4f4f7; --side-on:#eef0ff; --side-on-text:#4338ca;
        background:var(--side-bg); border-right:1px solid var(--side-line); color:var(--side-text); }
    html.dark .adm-side { --side-bg:#090d18; --side-line:rgba(255,255,255,.07); --side-text:#c3d4ea; --side-soft:#5a7898; --side-hover:rgba(255,255,255,.05); --side-on:rgba(99,102,241,.18); --side-on-text:#c7d2fe; }
    .adm-brand { display:flex; align-items:center; gap:8px; padding:14px 18px; border-bottom:1px solid var(--side-line); flex-shrink:0; }
    .adm-logo { width:38px; height:38px; border-radius:10px; background:#4f46e5; display:flex; align-items:center; justify-content:center; flex-shrink:0; }
    .adm-logo svg { width:22px; height:22px; fill:none; stroke:#fff; stroke-width:2; stroke-linejoin:round; }
    .adm-name { display:block; font-weight:800; font-size:15px; text-transform:uppercase; }
    .adm-muted { color:var(--side-soft); }
    .adm-section { padding:18px 10px 6px; font-size:12px; color:var(--side-soft); }
    .adm-link { display:flex; align-items:center; gap:12px; width:100%; padding:8px 10px; border-radius:8px; font-size:14px; line-height:1.3; color:var(--side-text); text-align:left; }
    .adm-link:hover, .adm-link.open { background:var(--side-hover); }
    .adm-link.on { background:var(--side-on); color:var(--side-on-text); font-weight:600; }
    .adm-icon, .adm-chevron { fill:none; stroke:currentColor; stroke-width:1.7; stroke-linecap:round; stroke-linejoin:round; flex-shrink:0; }
    .adm-icon { width:18px; height:18px; }
    .adm-chevron { width:14px; height:14px; transition:transform .15s; }
    .adm-sub { margin:2px 0 4px 19px; padding-left:11px; border-left:1px solid var(--side-line); }
    .adm-sub .adm-link { font-size:13.5px; padding:6px 10px; }
    .adm-count { font-size:11px; font-weight:700; min-width:20px; padding:1px 6px; border-radius:99px; text-align:center; background:#fee2e2; color:#b91c1c; }
    .adm-account { position:relative; padding:10px 12px; border-top:1px solid var(--side-line); flex-shrink:0; }
    .adm-card { display:flex; align-items:center; gap:10px; width:100%; padding:8px 10px; border:1px solid var(--side-line); border-radius:12px; }
    .adm-card:hover { background:var(--side-hover); }
    .adm-avatar { width:34px; height:34px; border-radius:99px; background:var(--side-on); color:var(--side-on-text); display:flex; align-items:center; justify-content:center; font-weight:700; flex-shrink:0; }
    .adm-pop { position:absolute; left:12px; right:12px; bottom:calc(100% - 4px); padding:6px; background:var(--side-bg); border:1px solid var(--side-line); border-radius:12px; box-shadow:0 10px 30px rgba(16,24,40,.14); }

    /* Shared look for every admin screen */
    html:not(.dark) body, html:not(.dark) main { background:#f7f7f9; }
    html:not(.dark) main .bg-white.rounded-xl, html:not(.dark) main .bg-white.rounded-2xl { border:1px solid #e9eaf0; box-shadow:0 1px 2px rgba(16,24,40,.04); }
    main table thead th { font-size:11px; font-weight:600; text-transform:uppercase; letter-spacing:.04em; }
    html:not(.dark) main table thead th { color:#6b7280; background:#fafafb; }
    html:not(.dark) main table tbody tr:hover { background:#fafaff; }
    main input:not([type=checkbox]):not([type=radio]):not([type=color]):focus, main select:focus, main textarea:focus {
        outline:none; border-color:#6366f1; box-shadow:0 0 0 3px rgba(99,102,241,.18); }
    .adm-tile { display:flex; align-items:center; gap:14px; padding:16px; border-radius:12px; border:1px solid #e9eaf0; background:#fff; }
    .adm-tile:hover { border-color:#c7d2fe; }
    .adm-tile-icon { width:42px; height:42px; border-radius:10px; display:flex; align-items:center; justify-content:center; flex-shrink:0; }
    .adm-tile-icon svg { width:20px; height:20px; fill:none; stroke:currentColor; stroke-width:1.8; stroke-linecap:round; stroke-linejoin:round; }
    html.dark .adm-tile { background:#141f33; border-color:rgba(255,255,255,.07); }
</style>
