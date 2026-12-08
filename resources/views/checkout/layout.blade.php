<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0f766e">
    <title>@yield('title') · {{ $tenant->name }}</title>
    {{-- Inline, tiny CSS and no JS framework: the page must load in under 1.5s on 3G. --}}
    <style>
        *{box-sizing:border-box}body{margin:0;font:15px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,"Noto Sans Bengali",sans-serif;background:#f1f5f9;color:#0f172a}
        .wrap{max-width:480px;margin:0 auto;padding:12px}.card{background:#fff;border-radius:14px;padding:16px;margin-bottom:12px;box-shadow:0 1px 2px #0001}
        .shop{display:flex;align-items:center;gap:8px;font-weight:600;color:#0f766e;margin:4px 2px 10px}
        h1{font-size:20px;margin:0 0 4px}.price{font-size:22px;font-weight:700;color:#0f766e}.muted{color:#64748b;font-size:13px}
        label{display:block;font-weight:600;font-size:13px;margin:12px 0 4px}input,select,textarea{width:100%;padding:11px 12px;border:1px solid #cbd5e1;border-radius:10px;font:inherit;background:#fff}
        textarea{min-height:70px}.opts{display:flex;flex-wrap:wrap;gap:8px}.opt input{display:none}.opt span{display:inline-block;padding:8px 12px;border:1px solid #cbd5e1;border-radius:999px;cursor:pointer}
        .opt input:checked+span{border-color:#0f766e;background:#ccfbf1;color:#115e59;font-weight:600}.opt.out span{opacity:.45;text-decoration:line-through}
        .row{display:flex;gap:8px}.row>*{flex:1}.btn{display:block;width:100%;padding:14px;border:0;border-radius:12px;background:#0f766e;color:#fff;font-size:17px;font-weight:700;margin-top:16px}
        .err{color:#b91c1c;font-size:13px;margin-top:4px}.sum{display:flex;justify-content:space-between;margin:4px 0}.total{font-weight:700;font-size:17px;border-top:1px dashed #cbd5e1;padding-top:8px}
        .steps{list-style:none;padding:0;margin:0}.steps li{padding:8px 0 8px 28px;position:relative;color:#94a3b8}.steps li:before{content:"";position:absolute;left:6px;top:13px;width:10px;height:10px;border-radius:50%;background:#cbd5e1}
        .steps li.done{color:#0f172a}.steps li.done:before{background:#0f766e}.badge{display:inline-block;padding:2px 8px;border-radius:999px;background:#fef3c7;color:#92400e;font-size:12px;font-weight:600}
        img.hero{width:100%;border-radius:12px;margin-bottom:10px;aspect-ratio:1/1;object-fit:cover;background:#e2e8f0}
    </style>
</head>
<body>
<div class="wrap">
    <div class="shop">🛍️ {{ $tenant->name }}</div>
    @yield('content')
    <p class="muted" style="text-align:center">Powered by SocialCart</p>
</div>
</body>
</html>
