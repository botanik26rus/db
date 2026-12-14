<x-filament-panels::page>
    <div class="fi-section p-5 space-y-3">
        <h2 class="text-lg font-semibold">Расширение Chrome · доступы к сайтам</h2>
        <p>Подключите расширение к HTTPS-адресу этой панели. Если вы уже вошли в панель, отдельный пароль не нужен. Выберите учётную запись в расширении, чтобы заполнить форму входа.</p>
        <p class="text-sm text-gray-500 dark:text-gray-400">Используются только точные HTTPS-домены и порты. Для почты, VPS и регистраторов задайте адрес веб-входа. API-пароли и токены не используются. Пустой адрес у других источников — адрес из карточки, если он предусмотрен.</p>
        @if(session('browser_access_status')) <p role="status" class="text-green-600 dark:text-green-400">{{ session('browser_access_status') }}</p> @endif
        @if($errors->any()) <p role="alert" class="text-red-600">{{ $errors->first() }}</p> @endif
    </div>
    @foreach($groups as $source=>$group)
        <div class="fi-section p-5 space-y-4" wire:key="browser-group-{{ $source }}">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-lg font-semibold">{{ $group['label'] }} · {{ count($group['rows']) }}</h2>
                @if(count($group['rows']))
                    <div class="flex gap-2">
                    @foreach([1=>'Включить все',0=>'Выключить все'] as $enabled=>$label)
                        <form method="POST" action="{{ route('browser-access.source',$source) }}">@csrf
                            <input type="hidden" name="enabled" value="{{ $enabled }}">
                            <x-filament::button type="submit" size="sm" color="gray">{{ $label }}</x-filament::button>
                        </form>
                    @endforeach
                    </div>
                @endif
            </div>
            @forelse($group['rows'] as $row)
                <form method="POST" action="{{ route('browser-access.update',[$source,$row['id']]) }}" class="border border-gray-200 dark:border-gray-700 rounded-xl p-4 space-y-3" autocomplete="off" wire:key="browser-{{ $source }}-{{ $row['id'] }}">@csrf
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div><strong>{{ $row['label'] }}</strong><p class="text-sm text-gray-500 dark:text-gray-400">{{ $row['login'] ?: 'Логин не указан' }} @if($row['email'] && $row['email']!==$row['login']) · {{ $row['email'] }} @endif</p></div>
                        <span class="text-sm {{ $row['ready'] ? 'text-green-600 dark:text-green-400' : 'text-gray-500' }}">{{ $row['ready'] ? 'Готово к заполнению' : (!$row['enabled'] ? 'Выключено' : 'Нужны данные входа') }}</span>
                    </div>
                    <div class="grid gap-3 md:grid-cols-2">
                        <label class="block text-sm">Адрес веб-входа
                            <x-filament::input.wrapper><x-filament::input type="url" name="browser_url" :value="$row['url']" :placeholder="$row['suggested'] ?: 'https://login.example.com'" maxlength="2048" /></x-filament::input.wrapper>
                        </label>
                        <div class="self-end text-sm text-gray-500 dark:text-gray-400">Совпадение: {{ $row['origin'] ?: 'не задано' }}</div>
                        @if($source==='registrar')
                            <label class="block text-sm">Логин / email для сайта
                                <x-filament::input.wrapper><x-filament::input name="browser_login" :value="$row['login']" maxlength="255" /></x-filament::input.wrapper>
                            </label>
                            <label class="block text-sm">Новый пароль сайта (не API)
                                <x-filament::input.wrapper><x-filament::input type="password" name="browser_password" autocomplete="new-password" placeholder="{{ $row['has_secret'] ? 'Сохранён; пустое поле не изменяет' : 'Введите пароль' }}" maxlength="4096" /></x-filament::input.wrapper>
                            </label>
                            <label class="text-sm"><input type="checkbox" name="clear_password" value="1"> Удалить сохранённый пароль сайта</label>
                        @endif
                    </div>
                    <div class="flex items-center justify-between gap-3 flex-wrap">
                        <label class="text-sm"><input type="hidden" name="browser_enabled" value="0"><input type="checkbox" name="browser_enabled" value="1" @checked($row['enabled'])> Использовать в Chrome</label>
                        <x-filament::button type="submit" size="sm">Сохранить</x-filament::button>
                    </div>
                </form>
            @empty <p class="text-sm text-gray-500">Нет учётных записей.</p> @endforelse
        </div>
    @endforeach
</x-filament-panels::page>
