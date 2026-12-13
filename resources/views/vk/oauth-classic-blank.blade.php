<!doctype html>
<html lang="ru"><head><meta charset="utf-8"><meta name="referrer" content="no-referrer"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Классическая авторизация ВКонтакте</title>
<style>body{font:16px system-ui;background:#f3f4f6;margin:0;padding:24px;color:#182132}main{max-width:640px;margin:6vh auto;background:white;border-radius:16px;padding:24px;box-shadow:0 6px 24px #0001}a{color:#245ec7}textarea,button{box-sizing:border-box;width:100%;padding:12px;margin:12px 0;border-radius:8px;font:inherit}button{background:#0077ff;color:white;border:0;cursor:pointer}small{color:#64748b}textarea{-webkit-text-security:disc}</style></head>
<body><main><h1>Классический OAuth</h1>
<p>Для доступа к сообщениям ВК требует собственную страницу <code>blank.html</code>. Автоматически вернуть результат в панель с неё нельзя.</p>
<ol><li><a href="{{ $authorizeUrl }}" target="_blank" rel="noopener noreferrer">Открыть авторизацию ВКонтакте</a> в новой вкладке.</li><li>Войти в нужный аккаунт и подтвердить разрешения.</li><li>Скопировать полный адрес итоговой страницы ВК и вставить его ниже.</li></ol>
<form id="callback" action="{{ route('vk.oauth.legacy', absolute: false) }}" method="post" autocomplete="off">@csrf
<label for="result">Адрес итоговой страницы ВК</label>
<textarea id="result" rows="3" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="32768" required placeholder="https://oauth.vk.com/blank.html#…"></textarea>
<p id="status" role="alert" aria-live="polite"></p>
<button type="submit">Проверить и сохранить токен</button></form>
<noscript>Для безопасной обработки адреса включите JavaScript.</noscript>
<p><small>Ссылка содержит секретный токен. Не отправляйте её в чат или другим людям. Авторизацию нужно завершить в течение 10 минут. Если ВК отказал в доступе, измените разрешения в приложении и начните заново.</small></p>
<p><a href="{{ $back }}">Вернуться к аккаунтам</a></p></main>
<script>
(() => {
    const form = document.getElementById('callback');
    const field = document.getElementById('result');
    const status = document.getElementById('status');
    form.addEventListener('submit', event => {
        event.preventDefault();
        let url;
        try { url = new URL(field.value.trim()); } catch { status.textContent = 'Вставьте полный адрес страницы ВК.'; return; }
        if (url.origin !== 'https://oauth.vk.com' || url.pathname !== '/blank.html' || url.username || url.password) {
            status.textContent = 'Ожидается адрес https://oauth.vk.com/blank.html.'; return;
        }
        const params = new URLSearchParams(url.hash.slice(1));
        if (!params.has('state') || (!params.has('access_token') && !params.has('error'))) {
            status.textContent = 'В адресе нет результата или state. Начните авторизацию заново.'; return;
        }
        for (const key of ['state','access_token','user_id','email','expires_in','scope','error']) {
            if (!params.has(key)) continue;
            if (params.getAll(key).length !== 1) { status.textContent = 'Некорректный результат авторизации.'; return; }
        }
        for (const key of ['state','access_token','user_id','email','expires_in','scope','error']) {
            if (!params.has(key)) continue;
            const input = document.createElement('input'); input.type = 'hidden'; input.name = key; input.value = params.get(key); form.append(input);
        }
        field.value = ''; field.disabled = true;
        form.submit();
    });
})();
</script></body></html>
