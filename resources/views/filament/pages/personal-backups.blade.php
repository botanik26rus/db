<x-filament-panels::page>
    @if (session('backup_success'))
        <div role="status" class="rounded-xl bg-success-50 p-4 text-success-800 dark:bg-success-950 dark:text-success-200">{{ session('backup_success') }}</div>
    @endif
    @if (session('backup_error'))
        <div role="alert" class="rounded-xl bg-danger-50 p-4 text-danger-800 dark:bg-danger-950 dark:text-danger-200">{{ session('backup_error') }}</div>
    @endif
    <x-filament::section heading="Скачать личные данные" description="Все модули, общие регистраторы, связи и доступные аватары. Чужие личные данные не включаются.">
        <form method="POST" action="{{ route('personal-backup.download') }}" class="space-y-5" autocomplete="off">
            @csrf
            <fieldset class="space-y-3">
                <legend class="text-sm font-semibold">Формат файла</legend>
                <label class="flex items-start gap-3"><input type="radio" name="format" value="xlsx" checked required class="mt-1"><span><strong>Excel (.xlsx)</strong><br><span class="text-sm text-gray-500">Листы, фильтры, переходы по связям. Без паролей и токенов.</span></span></label>
                <label class="flex items-start gap-3"><input type="radio" name="format" value="json" class="mt-1"><span><strong>JSON (.json)</strong><br><span class="text-sm text-gray-500">Структурированные данные и доступные файлы. Без секретов.</span></span></label>
                <label class="flex items-start gap-3"><input type="radio" name="format" value="zip" class="mt-1"><span><strong>Полный архив (.zip, AES-256)</strong><br><span class="text-sm text-gray-500">Excel, JSON, файлы и пароли. Открывается отдельным паролем, независимо от APP_KEY.</span></span></label>
            </fieldset>
            <div class="grid gap-4 md:grid-cols-2">
                <label class="space-y-2"><span class="block text-sm font-medium">Пароль архива (только для ZIP)</span><x-filament::input.wrapper><x-filament::input type="password" name="archive_password" autocomplete="new-password" maxlength="128" /></x-filament::input.wrapper><span class="block text-xs text-gray-500">Не менее 12 символов ASCII или 12 байт. Используйте длинный уникальный пароль.</span></label>
                <label class="space-y-2"><span class="block text-sm font-medium">Текущий пароль панели</span><x-filament::input.wrapper><x-filament::input type="password" name="password" autocomplete="current-password" required /></x-filament::input.wrapper></label>
            </div>
            <x-filament::button type="submit" icon="heroicon-o-arrow-down-tray">Сформировать и скачать</x-filament::button>
            <p class="text-sm text-gray-500">Браузер скачает файл. Храните его отдельно от сервера. Не распаковывайте полный архив в общедоступную папку. Имена файлов ZIP не шифруются. Удалённые в корзину аккаунты ВК включены; внешние аватары — только ссылки.</p>
        </form>
    </x-filament::section>
    <x-filament::section heading="Восстановить данные" description="Восстановление в текущего пользователя. Идентификаторы и связи переназначаются автоматически.">
        <form method="POST" action="{{ route('personal-backup.restore') }}" enctype="multipart/form-data" class="space-y-5" autocomplete="off">
            @csrf
            <label class="block space-y-2"><span class="block text-sm font-medium">Файл JSON или защищённый ZIP</span><input type="file" name="backup_file" accept=".json,.zip" required class="block w-full text-sm"><span class="block text-xs text-gray-500">До 64 МБ (JSON до 32 МБ); также действуют лимиты загрузки PHP.</span></label>
            <div class="grid gap-4 md:grid-cols-2">
                <label class="space-y-2"><span class="block text-sm font-medium">Пароль архива (для ZIP)</span><x-filament::input.wrapper><x-filament::input type="password" name="archive_password" autocomplete="off" maxlength="128" /></x-filament::input.wrapper></label>
                <label class="space-y-2"><span class="block text-sm font-medium">Текущий пароль панели</span><x-filament::input.wrapper><x-filament::input type="password" name="password" autocomplete="current-password" required /></x-filament::input.wrapper></label>
            </div>
            <p class="text-sm text-gray-600 dark:text-gray-400">Импорт предназначен прежде всего для новой установки или пустого аккаунта. Существующие записи не заменяются; при дубликатах операция отменяется. Общие регистраторы сопоставляются по названию и драйверу; недостающие может создать только администратор. JSON без секретов восстанавливает пустые пароли и токены — их придётся ввести заново, а API-подключения пересоздать. Для полного восстановления используйте ZIP. Excel предназначен для просмотра, а не для импорта.</p>
            <label class="flex items-start gap-3"><input type="checkbox" name="confirm_restore" value="yes" required class="mt-1"><span class="text-sm">Подтверждаю добавление записей из резервной копии в мой аккаунт.</span></label>
            <x-filament::button type="submit" color="warning" icon="heroicon-o-arrow-up-tray">Восстановить</x-filament::button>
        </form>
    </x-filament::section>
</x-filament-panels::page>
