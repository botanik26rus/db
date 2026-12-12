<!doctype html>
<html lang="ru"><head><meta charset="utf-8"><meta name="referrer" content="no-referrer"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Авторизация ВКонтакте</title></head>
<body><p id="status">Проверка результата авторизации…</p><noscript>Для классической авторизации необходимо включить JavaScript.</noscript>
<form id="callback" action="{{ route('vk.oauth.legacy', absolute: false) }}" method="post">@csrf</form>
<script>
(() => {
    const params = new URLSearchParams(location.hash.slice(1));
    history.replaceState(null, '', location.pathname);
    if (!params.has('state') || (!params.has('access_token') && !params.has('error'))) {
        document.getElementById('status').textContent = 'Нет результата авторизации или параметра state. Начните заново из панели.';
        return;
    }
    const form = document.getElementById('callback');
    for (const key of ['state','access_token','user_id','email','expires_in','scope','error']) {
        if (!params.has(key)) continue;
        const input = document.createElement('input'); input.type = 'hidden'; input.name = key; input.value = params.get(key); form.append(input);
    }
    form.submit();
})();
</script></body></html>
