{{-- Página de erro estática (sem JavaScript nem assets compilados): manutenção e falhas graves. --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>@yield('title') · VetorFlex</title>
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<style>
:root{color-scheme:light dark;--bg:#f7f9fc;--fg:#101827;--muted:#4f5d72;--brand:#0f766e;--card:#fff;--border:#e2e8f0}
@media (prefers-color-scheme:dark){:root{--bg:#0b1120;--fg:#e6edf5;--muted:#a0adc0;--brand:#2dd4bf;--card:#111a2c;--border:#23314a}}
*{box-sizing:border-box}body{margin:0;min-height:100vh;display:flex;flex-direction:column;background:var(--bg);color:var(--fg);font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif}
header{padding:20px 24px}.logo{display:inline-flex;align-items:center;gap:10px;font-weight:800;font-size:18px;text-decoration:none;color:var(--fg)}
.logo b{color:var(--brand)}main{flex:1;display:flex;align-items:center;justify-content:center;padding:24px}
.box{max-width:30rem;text-align:center}.code{color:var(--brand);font-weight:700;letter-spacing:.2em;font-size:13px}
h1{font-size:30px;line-height:1.15;margin:8px 0 12px}p{color:var(--muted);line-height:1.6;margin:0 0 24px}
a.btn{display:inline-block;background:var(--brand);color:#fff;padding:12px 22px;border-radius:10px;font-weight:600;text-decoration:none}
@media (prefers-color-scheme:dark){a.btn{color:#042f2e}}
</style>
</head>
<body>
<header><a class="logo" href="/"><svg width="34" height="34" viewBox="0 0 48 48" aria-hidden="true"><rect width="48" height="48" rx="11" fill="#101827"/><g fill="none" stroke-linecap="round" stroke-width="7"><path d="M11.5 12.5 22 35.5" stroke="#14b8a6"/><path d="M29.2 32.2 34.4 20.6" stroke="#3b82f6"/></g><rect x="33.4" y="6.2" width="8.4" height="8.4" rx="2.4" fill="#2dd4bf"/></svg><span>Vetor<b>Flex</b></span></a></header>
<main><div class="box">
<div class="code">ERRO @yield('code')</div>
<h1>@yield('title')</h1>
<p>@yield('message')</p>
<a class="btn" href="@yield('href', '/')">@yield('action', 'Tentar novamente')</a>
</div></main>
</body>
</html>
