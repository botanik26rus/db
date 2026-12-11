<x-filament-panels::page>
    <style>
        .pb-layout { display:grid; gap:1.5rem; }
        .pb-hero { display:flex; align-items:center; gap:1rem; padding:1.25rem 1.5rem; border:1px solid #d1d5db; border-radius:1rem; background:linear-gradient(125deg,#f9fafb,#fff); }
        .pb-hero-icon { display:grid; place-items:center; flex:none; width:3rem; height:3rem; border-radius:.85rem; background:#fef3c7; color:#92400e; }
        .pb-hero-icon svg,.pb-format-icon svg { width:1.5rem; height:1.5rem; }
        .pb-hero h2 { font-size:1.125rem; font-weight:650; }
        .pb-muted { color:#6b7280; font-size:.875rem; line-height:1.55; }
        .pb-form { display:grid; gap:1.25rem; }
        .pb-formats { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:.85rem; }
        .pb-choice { position:relative; cursor:pointer; display:flex; flex-direction:column; gap:.65rem; min-width:0; border:1px solid #d1d5db; border-radius:.85rem; padding:1rem; transition:border-color .15s,background .15s; }
        .pb-choice:has(input:checked) { border-color:#d97706; box-shadow:0 0 0 1px #d97706; background:#fffbeb; }
        .pb-choice:focus-within { outline:2px solid #d97706; outline-offset:2px; }
        .pb-choice input { position:absolute; top:1rem; right:1rem; accent-color:#b45309; }
        .pb-format-icon { width:2.4rem; height:2.4rem; border-radius:.65rem; display:grid; place-items:center; background:#f3f4f6; color:#374151; }
        .pb-format-icon.excel { background:#dcfce7; color:#166534; }
        .pb-format-icon.archive { background:#fef3c7; color:#92400e; }
        .pb-title { font-weight:650; font-size:.95rem; }
        .pb-label { display:block; font-size:.875rem; font-weight:600; margin-bottom:.45rem; }
        .pb-options { display:grid; gap:.85rem; padding:1rem; border:1px solid #e5e7eb; border-radius:.75rem; background:#f9fafb; }
        .pb-notice { display:flex; align-items:flex-start; gap:.65rem; border:1px solid #fcd34d; background:#fffbeb; color:#92400e; padding:.85rem 1rem; border-radius:.75rem; font-size:.875rem; line-height:1.55; }
        .pb-notice svg { width:1.25rem; height:1.25rem; flex:none; margin-top:.15rem; }
        .pb-check { display:flex; align-items:flex-start; gap:.65rem; font-size:.875rem; line-height:1.5; }
        .pb-check input { flex:none; margin-top:.2rem; accent-color:#b45309; }
        .pb-footer { display:flex; flex-wrap:wrap; align-items:center; gap:1rem; padding-top:.9rem; border-top:1px solid #e5e7eb; }
        .pb-footer p { flex:1; min-width:12rem; }
        .pb-file { border:1px dashed #9ca3af; border-radius:.75rem; padding:1rem; }
        .pb-file input { display:block; width:100%; font-size:.875rem; }
        .pb-file input::file-selector-button { border:0; border-radius:.4rem; background:#e5e7eb; color:#111827; padding:.45rem .7rem; margin-right:.75rem; cursor:pointer; }
        .dark .pb-hero { background:#18181b; border-color:#3f3f46; }
        .dark .pb-muted { color:#a1a1aa; }
        .dark .pb-choice { border-color:#3f3f46; }
        .dark .pb-choice:has(input:checked) { background:#422c16; border-color:#f59e0b; }
        .dark .pb-options { background:#18181b; border-color:#3f3f46; }
        .dark .pb-notice { background:#422c16; border-color:#92400e; color:#fde68a; }
        .dark .pb-footer { border-color:#3f3f46; }
        @media(max-width:700px) { .pb-formats { grid-template-columns:1fr; } .pb-hero { padding:1rem; } .pb-footer { align-items:stretch; } }
    </style>
    <div class="pb-layout">
        <div class="pb-hero">
            <div class="pb-hero-icon"><x-filament::icon icon="heroicon-o-circle-stack" /></div>
            <div><h2>Ваши данные — у вас</h2><p class="pb-muted">Скачайте личную копию данных модулей панели, связей и доступных вложений. Сторонние таблицы базы не включаются. Для скачивания и восстановления достаточно действующей авторизованной сессии.</p></div>
        </div>
        @if (session('backup_success'))
            <div role="status" class="rounded-xl bg-success-50 p-4 text-success-800 dark:bg-success-950 dark:text-success-200">{{ session('backup_success') }}</div>
        @endif
        @if (session('backup_error'))
            <div role="alert" class="pb-notice"><x-filament::icon icon="heroicon-o-exclamation-triangle" />{{ session('backup_error') }}</div>
        @endif
        <x-filament::section heading="Скачать резервную копию" description="Выберите подходящий формат. Связи сохраняются во всех форматах." icon="heroicon-o-arrow-down-tray">
            <form method="POST" action="{{ route('personal-backup.download') }}" class="pb-form" autocomplete="off" x-data="{ format: 'xlsx', hasPassword: false }">
                @csrf
                <fieldset>
                    <legend class="pb-label">Формат файла</legend>
                    <div class="pb-formats">
                        <label class="pb-choice"><input type="radio" name="format" value="xlsx" x-model="format" checked required><span class="pb-format-icon excel"><x-filament::icon icon="heroicon-o-table-cells" /></span><span class="pb-title">Excel (.xlsx)</span><span class="pb-muted">Таблицы, фильтры и ссылки между записями. Без паролей и токенов.</span></label>
                        <label class="pb-choice"><input type="radio" name="format" value="json" x-model="format"><span class="pb-format-icon"><x-filament::icon icon="heroicon-o-code-bracket" /></span><span class="pb-title">JSON (.json)</span><span class="pb-muted">Данные для восстановления, включая доступные вложения. Без секретов.</span></label>
                        <label class="pb-choice"><input type="radio" name="format" value="zip" x-model="format"><span class="pb-format-icon archive"><x-filament::icon icon="heroicon-o-archive-box" /></span><span class="pb-title">Архив (.zip)</span><span class="pb-muted">Excel, JSON, вложения. Пароли и шифрование — по вашему выбору.</span></label>
                    </div>
                </fieldset>
                <div class="pb-options" x-show="format === 'zip'" x-cloak>
                    <label><span class="pb-label">Пароль архива (необязательно)</span><x-filament::input.wrapper><x-filament::input type="password" name="archive_password" autocomplete="new-password" minlength="12" maxlength="128" x-bind:disabled="format !== 'zip'" x-on:input="hasPassword = $event.target.value.length > 0" /></x-filament::input.wrapper></label>
                    <p class="pb-muted">Если задан пароль (12–128 байт), архив шифруется AES-256 и включает все секреты. Без пароля создаётся обычный ZIP.</p>
                    <div x-show="!hasPassword">
                        <label class="pb-check"><input type="checkbox" name="include_plain_secrets" value="yes" x-bind:disabled="format !== 'zip' || hasPassword"><span><strong>Включить пароли и токены в ZIP без шифрования</strong><br><span class="pb-muted">По умолчанию выключено. Включайте только для хранения на доверенном устройстве.</span></span></label>
                        <div class="pb-notice" style="margin-top:.75rem"><x-filament::icon icon="heroicon-o-exclamation-triangle" /><span>Незашифрованный ZIP может открыть любой, кто получит файл. Если включены секреты, они будут доступны в открытом виде.</span></div>
                    </div>
                </div>
                <div class="pb-footer"><x-filament::button type="submit" icon="heroicon-o-arrow-down-tray">Скачать копию</x-filament::button><p class="pb-muted">Файл скачивается напрямую. Храните резервные копии вне сервера. Внешние аватары сохраняются как ссылки.</p></div>
            </form>
        </x-filament::section>
        <x-filament::section heading="Восстановить данные" description="Добавление записей в текущий аккаунт с автоматическим восстановлением связей." icon="heroicon-o-arrow-up-tray">
            <form method="POST" action="{{ route('personal-backup.restore') }}" enctype="multipart/form-data" class="pb-form" autocomplete="off" x-data="{ isZip: false }">
                @csrf
                <label class="pb-file"><span class="pb-label">Файл резервной копии</span><input type="file" name="backup_file" accept=".json,.zip" required x-on:change="isZip = ($event.target.files[0]?.name || '').toLowerCase().endsWith('.zip')"><span class="pb-muted">JSON до 32 МБ, ZIP до 64 МБ (с учётом лимитов PHP). Excel предназначен для просмотра.</span></label>
                <div class="pb-options" x-show="isZip" x-cloak>
                    <label><span class="pb-label">Пароль архива (если установлен)</span><x-filament::input.wrapper><x-filament::input type="password" name="archive_password" autocomplete="off" maxlength="128" x-bind:disabled="!isZip" /></x-filament::input.wrapper></label>
                    <label class="pb-check"><input type="checkbox" name="confirm_plain_secrets" value="yes" x-bind:disabled="!isZip"><span>Разрешить восстановление паролей и токенов из незашифрованного ZIP (если он их содержит).</span></label>
                </div>
                <div class="pb-notice"><x-filament::icon icon="heroicon-o-information-circle" /><span>Существующие записи не заменяются. При конфликте импорт отменяется. Общие регистраторы сопоставляются с имеющимися. В копиях без секретов пароли и API-доступы придётся настроить заново.</span></div>
                <label class="pb-check"><input type="checkbox" name="confirm_restore" value="yes" required><span>Подтверждаю добавление данных в мой аккаунт.</span></label>
                <div class="pb-footer"><x-filament::button type="submit" color="warning" icon="heroicon-o-arrow-up-tray">Восстановить данные</x-filament::button><p class="pb-muted">Рекомендуется для новой установки или пустого аккаунта.</p></div>
            </form>
        </x-filament::section>
    </div>
</x-filament-panels::page>
