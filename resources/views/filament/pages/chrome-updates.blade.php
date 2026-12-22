<x-filament-panels::page>
    @php
        $version = app(\App\Services\Browser\ChromeExtension::class)->version();
        $release = app(\App\Services\Browser\ChromeRelease::class)->current();
    @endphp
    <x-filament::section heading="Версии">
        <p>Версия в проекте: {{ $version ?? '—' }}</p>
        <p>Опубликованная версия: {{ $release['version'] ?? 'Не опубликована' }}</p>
        @if ($version)
            <x-filament::button tag="a" :href="route('chrome-extension.download', ['version'=>$version])" icon="heroicon-o-arrow-down-tray">Скачать ZIP</x-filament::button>
        @endif
    </x-filament::section>
    @if ($release)
        <x-filament::section heading="Автоматическая установка и обновление (Google Chrome, Linux)">
            <p>ID: {{ $release['id'] }}</p>
            <p>Сервер обновлений: {{ $release['url'] }}/chrome-updates/update.xml</p>
            <p>Выполните один раз на компьютере с Chrome. Политика применяется ко всем профилям этого браузера на компьютере и принудительно устанавливает расширение.</p>
            <pre class="whitespace-pre-wrap break-all" dir="ltr">sudo install -d -m 755 /etc/opt/chrome/policies/managed
printf '%s\n' '{{ json_encode(['ExtensionInstallForcelist'=>[$release['id'].';'.$release['url'].'/chrome-updates/update.xml']], JSON_UNESCAPED_SLASHES) }}' | sudo tee /etc/opt/chrome/policies/managed/personal-panel.json >/dev/null
sudo chmod 644 /etc/opt/chrome/policies/managed/personal-panel.json</pre>
            <p>Если уже используется ExtensionInstallForcelist, объедините списки в существующей политике вместо создания второй. Откройте chrome://policy и обновите политики. После установки удалите старую распакованную копию и авторизуйтесь в новой.</p>
            <p>Для удаления управляемой установки удалите созданный файл политики и обновите политики Chrome.</p>
        </x-filament::section>
    @else
        <x-filament::section heading="Автоматическое обновление">Администратор должен опубликовать первую версию. APP_URL должен содержать публичный HTTPS-адрес проекта.</x-filament::section>
    @endif
</x-filament-panels::page>
