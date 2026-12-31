@extends('telegram.layout')
@section('title','Настройки API')
@section('content')
<div class="card">
<h1>Настройки Telegram API</h1>
<p class="muted">Одна пара API ID и API Hash для всех Telegram-аккаунтов вашего пользователя панели. Получить её можно в <a href="https://my.telegram.org" target="_blank" rel="noopener noreferrer">my.telegram.org</a>.</p>
<p><strong>{{ $configured ? 'API настроен' : 'API не настроен' }}</strong></p>
<p class="muted">Транспорт MTProto: {{ config('telegram.transport') === 'wss' ? 'WebSocket (TLS)' : 'TCP' }}. Изменяется администратором сервера.</p>
<form method="post" action="{{ route('telegram.settings.save') }}" autocomplete="off">
@csrf
<label for="api-id">API ID</label>
<input id="api-id" name="api_id" type="text" inputmode="numeric" pattern="[1-9][0-9]{0,9}" maxlength="10" required autocomplete="off">
<label for="api-hash">API Hash</label>
<input id="api-hash" name="api_hash" type="password" pattern="[a-fA-F0-9]{32}" maxlength="32" required autocomplete="new-password">
<p class="muted">Оба значения хранятся зашифрованными и не показываются повторно. Чтобы заменить их, завершите все Telegram-сессии.</p>
<button type="submit" class="primary">Сохранить настройки</button>
</form>
</div>
@endsection
