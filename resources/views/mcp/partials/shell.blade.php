{{-- Moldura visual das telas de login/autorização do MCP (identidade BrasaPay). --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title ?? 'Conectar IA' }} · {{ config('getfy.app_name', config('app.name', 'BrasaPay')) }}</title>
    <link rel="icon" href="{{ asset('images/brasapay/icone.png') }}">
    <style>
        :root { --ink:#0b2a33; --ink2:#3d5961; --ink3:#6b858c; --teal:#0a7179; --teal-h:#06545a; --teal-soft:#e6f3f1; --lime:#8cd44e; --line:#e3ecec; --bg:#f4f8f8; --deep:#072128; }
        * { box-sizing: border-box; }
        body { margin:0; font-family: Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif; color:var(--ink); background:
            radial-gradient(900px 500px at 85% -10%, rgba(140,212,78,.18), transparent 60%),
            radial-gradient(800px 500px at -10% 110%, rgba(10,113,121,.16), transparent 60%), var(--bg); }
        .wrap { min-height:100vh; display:flex; flex-direction:column; align-items:center; justify-content:center; padding:28px 18px; }
        .brand { display:flex; align-items:center; gap:10px; margin-bottom:22px; font-weight:700; font-size:1.05rem; letter-spacing:-.01em; }
        .brand img { width:34px; height:34px; }
        .card { width:100%; max-width:440px; background:#fff; border:1px solid var(--line); border-radius:20px; padding:30px 28px; box-shadow:0 20px 50px -24px rgba(7,33,40,.28); }
        .pair { display:flex; align-items:center; justify-content:center; gap:12px; margin-bottom:18px; }
        .pair .dot { width:46px; height:46px; border-radius:14px; display:flex; align-items:center; justify-content:center; font-weight:700; }
        .pair .ai { background:var(--deep); color:#fff; font-size:.85rem; }
        .pair .bp { background:var(--teal-soft); }
        .pair .bp img { width:28px; height:28px; }
        .pair .link { width:34px; border-top:2px dashed #c7d7d8; }
        h1 { font-size:1.3rem; line-height:1.3; margin:0 0 8px; text-align:center; letter-spacing:-.015em; }
        p { font-size:.94rem; line-height:1.55; color:var(--ink2); margin:0 0 12px; }
        .center { text-align:center; }
        ul.list { list-style:none; padding:0; margin:16px 0; display:grid; gap:9px; }
        ul.list li { display:flex; gap:10px; font-size:.9rem; line-height:1.45; color:var(--ink2); }
        ul.list li::before { content:""; flex:0 0 18px; height:18px; margin-top:1px; border-radius:50%; background:var(--teal-soft) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%230a7179' stroke-width='3' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M20 6 9 17l-5-5'/%3E%3C/svg%3E") center/11px no-repeat; }
        ul.list li.no::before { background:#f3f4f4 url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%236b858c' stroke-width='3' stroke-linecap='round'%3E%3Cpath d='M18 6 6 18M6 6l12 12'/%3E%3C/svg%3E") center/10px no-repeat; }
        .note { font-size:.8rem; color:var(--ink3); background:var(--bg); border-radius:12px; padding:10px 12px; margin:14px 0 0; }
        .actions { display:flex; flex-direction:column; gap:9px; margin-top:20px; }
        .btn { display:block; width:100%; text-align:center; text-decoration:none; border:0; border-radius:12px; padding:13px 16px; font:inherit; font-weight:600; font-size:.95rem; cursor:pointer; transition:background .15s; }
        .primary { background:var(--teal); color:#fff; }
        .primary:hover { background:var(--teal-h); }
        .ghost { background:transparent; color:var(--ink2); }
        .ghost:hover { background:var(--bg); }
        .small { font-size:.8rem; color:var(--ink3); text-align:center; margin-top:16px; }
        .small a { color:var(--teal); }
        code { font-size:.78rem; word-break:break-all; color:var(--ink3); }
    </style>
</head>
<body>
    <div class="wrap">
        <div class="brand">
            <img src="{{ asset('images/brasapay/icone.png') }}" alt="">
            {{ config('getfy.app_name', config('app.name', 'BrasaPay')) }}
        </div>
        <div class="card">
            @yield('card')
        </div>
        <p class="small">Conexão segura. A IA nunca vê a sua senha.</p>
    </div>
</body>
</html>
