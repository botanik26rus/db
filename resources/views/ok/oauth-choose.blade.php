<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Получить токен Одноклассников</title>
    <style>
        body{font:16px system-ui;margin:0;padding:24px;color:#1f2937;background:#f4f4f5}main{max-width:620px;margin:5vh auto;padding:24px;background:white;border-radius:14px;box-shadow:0 6px 24px #0001}
        h1{font-size:24px;margin-top:0}label{display:block;margin-top:14px}select,button{box-sizing:border-box;width:100%;padding:12px;border:1px solid #d4d4d8;border-radius:8px;font:inherit;margin-top:6px}button{background:#d85c13;color:white;border:0;cursor:pointer;margin-top:20px}a{color:#b45309}code{overflow-wrap:anywhere}small{color:#52525b;display:block;margin-top:12px}aside{background:#fff7ed;border:1px solid #fed7aa;border-radius:8px;padding:12px;margin:16px 0}
        @media(prefers-color-scheme:dark){body{background:#18181b;color:#e4e4e7}main{background:#27272a}select{color:inherit;background:#18181b;border-color:#52525b}aside{background:#431407;border-color:#9a3412}small{color:#d4d4d8}a{color:#fdba74}}
    </style>
</head>
<body><main>
    <h1>Получить токен Одноклассников</h1>
    <aside>Для существующих приложений с поддержкой классического OAuth OK REST. Новый вход через VK ID сам по себе не подтверждает доступ к OK REST. Если ОК не разрешит классический OAuth, используйте получение токена в настройках своего приложения.</aside>
    @if($accounts->isEmpty())
        <p>Сначала добавьте аккаунт Одноклассников с корректным OK ID.</p>
    @elseif($applications->isEmpty())
        <p>Сначала <a href="{{ $createApp }}">добавьте приложение Одноклассников</a>.</p>
    @else
        <form method="post" action="{{ route('ok.oauth.start', absolute:false) }}">
            @csrf
            @if($target)
                <p>Аккаунт: {{ $target->username ?: 'Без имени' }} · OK ID {{ $target->okid ?: 'не задан' }} · #{{ $target->id }}</p>
                <input type="hidden" name="account" value="{{ $target->id }}">
            @else
                <label for="account">Аккаунт</label>
                <select id="account" name="account" required>
                    <option value="">Выберите аккаунт</option>
                    @foreach($accounts as $account)
                        <option value="{{ $account->id }}">#{{ $account->id }} · {{ $account->okid ?: 'Без OK ID' }} · {{ $account->username }}</option>
                    @endforeach
                </select>
            @endif
            @if($fixedApp)
                <p>Приложение: {{ $fixedApp->name }} · {{ $fixedApp->client_id }}</p>
                <input type="hidden" name="application" value="{{ $fixedApp->id }}">
            @else
                <label for="application">Приложение</label>
                <select id="application" name="application" required>
                    @foreach($applications as $app)
                        <option value="{{ $app->id }}">{{ $app->name }} · ID {{ $app->client_id }} · {{ $app->scope ?: 'VALUABLE_ACCESS' }}</option>
                    @endforeach
                </select>
            @endif
            <small>Разрешённый адрес возврата в настройках OAuth приложения: <code>{{ $callback }}</code></small>
            <small>Войдите именно в выбранный аккаунт и подтвердите разрешения на сайте ОК. Токен будет сохранён отдельной записью после проверки OK ID. Старые токены не заменяются.</small>
            <button type="submit">Авторизоваться в Одноклассниках (классический OAuth)</button>
        </form>
    @endif
    <p><a href="https://apiok.ru/dev/app/create" target="_blank" rel="noopener noreferrer">Официальная инструкция для токена создателя приложения</a></p>
    <p><a href="{{ $back }}">Вернуться в панель</a></p>
</main></body>
</html>
