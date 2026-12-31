<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title') — Telegram</title>
<style>
:root{color-scheme:light dark;--bg:#f4f6fb;--card:#fff;--text:#202938;--muted:#617083;--border:#d9e0eb;--accent:#4f46e5;--danger:#b91c1c}
@media(prefers-color-scheme:dark){:root{--bg:#111827;--card:#1f2937;--text:#f3f4f6;--muted:#abb6c5;--border:#435065;--accent:#818cf8;--danger:#f87171}}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--text);font:15px/1.5 system-ui,sans-serif}
main{max-width:760px;margin:40px auto;padding:16px}h1{font-size:26px;margin:0 0 6px}h2{font-size:19px;margin:0 0 12px}p{margin:8px 0 16px}.card{background:var(--card);border:1px solid var(--border);border-radius:14px;padding:24px;margin:16px 0}
a{color:var(--accent);text-decoration:none}a:hover{text-decoration:underline}label{display:block;font-weight:600;margin:12px 0 6px}
input:not([type=checkbox]){width:100%;padding:11px 12px;background:var(--card);color:var(--text);border:1px solid var(--border);border-radius:8px;font:inherit}
button{border:1px solid var(--border);border-radius:8px;padding:10px 15px;font:600 14px system-ui;cursor:pointer;background:var(--card);color:var(--text);min-height:44px}
button.primary{background:var(--accent);color:white;border-color:transparent}button.danger{color:var(--danger)}.buttons{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px}
.muted{color:var(--muted);font-size:14px}.notice{border:1px solid var(--accent);border-radius:10px;padding:12px;margin:16px 0;background:var(--card)}
</style>
</head>
<body><main>
<a href="{{ $back }}">← Вернуться в Telegram</a>
@if(session('telegram_notice'))<div class="notice" role="status">{{ session('telegram_notice') }}</div>@endif
@yield('content')
</main></body></html>
