<dl class="personal-user-details">
    <div><dt>Имя</dt><dd>{{ $user->name }}</dd></div>
    <div><dt>E-mail</dt><dd>{{ $user->email }}</dd></div>
    <div><dt>Роль</dt><dd>{{ $user->isSuperAdmin() ? 'Super Admin' : 'Пользователь' }}</dd></div>
    <div><dt>Создан</dt><dd>{{ $user->created_at?->timezone(config('app.display_timezone'))->format('d.m.Y H:i') ?? '—' }}</dd></div>
</dl>
