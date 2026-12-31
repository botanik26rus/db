@extends('telegram.layout')
@section('title','Авторизация и импорт')
@section('content')
<div class="card">
<h1>{{ $account->name }}</h1>
<p class="muted">{{ $phone ?? 'Номер не привязан' }} · {{ $account->telegram_id ? 'Telegram ID: '.$account->telegram_id : 'ID ещё не подтверждён' }}</p>
@if(!$configured)
<p>Для авторизации сначала <a href="{{ route('telegram.settings') }}">настройте API ID и API Hash</a>.</p>
@endif
@if(!$phone)
<p>Для входа по номеру телефона привяжите его в карточке аккаунта.</p>
@elseif($configured && in_array($stage,['none','expired'],true))
<h2>Авторизация</h2>
<p class="muted">Код поступит способом, который определит Telegram. Если он не пришёл, проверьте приложение Telegram на уже авторизованном устройстве.</p>
<form method="post" action="{{ route('telegram.session.operate',['account'=>$account->id]) }}">
@csrf
<input type="hidden" name="operation" value="send_code">
<button class="primary">Запросить код</button>
</form>
@elseif($configured && $stage==='code_required')
<h2>Подтверждение входа</h2>
<form method="post" action="{{ route('telegram.session.operate',['account'=>$account->id]) }}" autocomplete="off">
@csrf
<input type="hidden" name="operation" value="code">
<label for="code">Код Telegram</label>
<input id="code" name="code" type="password" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{3,12}" maxlength="12" required>
<div class="buttons"><button class="primary">Подтвердить</button></div>
</form>
@elseif($configured && $stage==='password_required')
<h2>Двухэтапная проверка</h2>
<form method="post" action="{{ route('telegram.session.operate',['account'=>$account->id]) }}" autocomplete="off">
@csrf
<input type="hidden" name="operation" value="password">
<label for="password">Облачный пароль</label>
<input id="password" name="password" type="password" autocomplete="new-password" maxlength="4096" required>
<p class="muted">Этот ввод используется только для входа. Пароль здесь не сохраняется.</p>
<button class="primary">Подтвердить вход</button>
</form>
@elseif($configured && $stage==='authorized')
<h2>Сессия сохранена</h2>
<p class="muted">Обновите профиль или загрузите данные. Импорт ничего не удаляет. Для загрузки токенов сначала импортируйте ботов; BotFather используется только для чтения текущего токена, не перевыпуска. Не открывайте его меню одновременно с импортом.</p>
<div class="buttons">
@foreach(['check'=>'Обновить аккаунт','bots'=>'Загрузить ботов','tokens'=>'Загрузить токены ботов (до 3)','communities'=>'Загрузить каналы и группы','logout'=>'Завершить сессию'] as $operation=>$label)
<form method="post" action="{{ route('telegram.session.operate',['account'=>$account->id]) }}">
@csrf
<input type="hidden" name="operation" value="{{ $operation }}">
<button class="{{ in_array($operation,['bots','communities'])?'primary':($operation==='logout'?'danger':'') }}">{{ $label }}</button>
</form>
@endforeach
</div>
@elseif($stage==='error')
<p>Не удалось прочитать состояние сессии. При необходимости удалите её локально.</p>
@endif
</div>
@if($stage!=='none')
<div class="card">
<h2>{{ in_array($stage,['code_required','password_required','expired'],true)?'Отменить авторизацию':'Удалить локальную сессию' }}</h2>
<p class="muted">Удаление локального ключа не отзывает сессию на стороне Telegram. Если обычное завершение сессии не удалось, отзовите её также в официальном приложении: Настройки → Устройства.</p>
<form method="post" action="{{ route('telegram.session.operate',['account'=>$account->id]) }}">
@csrf
<input type="hidden" name="operation" value="discard">
<label><input type="checkbox" name="confirm" value="yes" required> Подтверждаю удаление локальной сессии</label>
<button class="danger">Удалить локально</button>
</form>
</div>
@endif
@endsection
