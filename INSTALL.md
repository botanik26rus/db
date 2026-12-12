# Установка и эксплуатация фонового мониторинга

Инструкция для уже установленного проекта Digital Inventory (Laravel 13, PHP 8.4+).
Все примеры предполагают Linux и одну установку приложения. Для новой установки сначала выполните обычную установку Laravel из README; здесь только фоновые процессы. Путь `/var/www/digital-inventory`, PHP `/usr/bin/php` и пользователь `www-data` — примеры, замените их своими. Не запускайте приложение, Artisan или workers от root; root нужен только для настройки системных служб/cron. Веб-пользователь должен иметь доступ к `.env`, базе, `storage` и `bootstrap/cache`.

## 1. Обновление проекта

Создайте резервную копию БД, файлов и APP_KEY. Не меняйте APP_KEY. На локальной отдельной тестовой БД: `php artisan optimize:clear`, `php artisan migrate`, `php artisan test`. После публикации проверенного коммита на сервере выполните `git pull --ff-only`, `php artisan migrate --force`, `php artisan optimize:clear`. Не копируйте `.env.example` поверх рабочего `.env`.

## 2. Настройки рабочего .env

```dotenv
QUEUE_CONNECTION=database
CACHE_STORE=database
DB_QUEUE_RETRY_AFTER=90
VK_MONITOR_ENABLED=true
VK_TOKEN_CHECKS_PER_MINUTE=10
VK_TOKEN_INTERVAL_MINUTES=60
VK_STATS_CHECKS_PER_MINUTE=10
VK_STATS_INTERVAL_MINUTES=60
VK_API_VERSION=5.199
```

Существующий Redis можно сохранить (`QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`), с retry_after > 45 сек. Database/Redis должны быть общими для scheduler и workers. Не используйте sync или array для фонового режима. Таблицы `jobs`, `failed_jobs`, `cache`, `cache_locks` уже предусмотрены исходными миграциями.

`*_CHECKS_PER_MINUTE` — общий максимум постановок в очередь за запуск и лимит обработок в минуту для каждой очереди (0 отключает очередь, верхняя граница 120). Это не число запросов HTTP: одна задача статистики может сделать до 3 запросов. Начните с небольших значений (5–10), снижайте при ошибке VK 6/29. `*_INTERVAL_MINUTES` — минимальная пауза между попытками проверки одного аккаунта, не гарантия фактической периодичности. При большом числе аккаунтов, очереди, сбоях или лимитах проверка может быть позже. `VK_MONITOR_ENABLED=false` отключает плановую постановку и исполнение задач. Ручные действия работают отдельно, с сохранёнными данными, без фонового режима. Не применяйте неподдерживаемые токены или обходы ограничений API. Доступ к данным зависит от типа токена и выданных прав.

После изменения `.env` выполните `php artisan optimize:clear`, при необходимости `php artisan config:cache`, `php artisan queue:restart`. На production `APP_DEBUG=false`, HTTPS, закрытый доступ к `.env`, БД и журналам. Токены/пароли ВК остаются в прежнем формате хранения, как согласовано в AGENTS.md; миграция шифрования старых данных не входит в эту дельту. Не включайте HTTP debug или журналирование тел запросов.

## 3. Scheduler (cron)

От root откройте crontab пользователя приложения:

```bash
sudo crontab -u www-data -e
```

Добавьте одну строку (если scheduler уже настроен, не дублировать):

```cron
* * * * * cd /var/www/digital-inventory && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

Проверка из корня проекта от пользователя приложения:

```bash
php artisan schedule:list
php artisan vk:monitor-dispatch
```

В списке должна быть команда `vk:monitor-dispatch` с периодом каждую минуту. Команда ставит задачи, не заменяет workers.

## 4. Два worker через systemd (рекомендуется)

От root создайте `/etc/systemd/system/digital-inventory-vk@.service`:

```ini
[Unit]
Description=Digital Inventory queue %i
After=network.target

[Service]
Type=simple
User=www-data
Group=www-data
WorkingDirectory=/var/www/digital-inventory
ExecStart=/usr/bin/php artisan queue:work --queue=%i --sleep=3 --timeout=45 --memory=128 --max-time=3600
Restart=always
RestartSec=5
TimeoutStopSec=60
KillSignal=SIGTERM

[Install]
WantedBy=multi-user.target
```

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now digital-inventory-vk@vk-tokens.service digital-inventory-vk@vk-stats.service
sudo systemctl status digital-inventory-vk@vk-tokens.service digital-inventory-vk@vk-stats.service
sudo journalctl -u digital-inventory-vk@vk-tokens.service -u digital-inventory-vk@vk-stats.service -n 100
```

Для хостинга без root: настройте cron в панели и два постоянных процесса через доступный менеджер процессов, либо попросите администратора. Если длительные процессы запрещены, согласуйте с хостером периодический `queue:work --queue=vk-tokens --stop-when-empty --max-time=50 --timeout=45` и аналогичную команду для `vk-stats` с защитой от перекрытия (например `flock -n` на отдельном lock-файле для каждой очереди). Не запускайте одновременно systemd и альтернативный cron worker. Если используется Supervisor, заведите два процесса с теми же командами, отдельными очередями и автозапуском.

## 5. Проверка и диагностика

В карточке своего аккаунта ВК с сохранённым действующим пользовательским токеном нажмите «Проверить токен», затем «Обновить статистику». Обновите страницу для получения свежих результатов фоновых проверок. Проверьте другой токен, пустой, невалидный и недоступный API: ошибки должны отображаться раздельно, счётчики не должны превращаться в ноль из-за ошибки. VK ID должен совпасть с владельцем токена (число, `id123` либо short name). Численность друзей и подписчиков, аватар (URL), last_seen и online доступны только если VK вернул их. Списки людей и переписка не скачиваются. Последний онлайн — снимок, не присутствие в реальном времени. Старый загруженный аватар сохраняется.

```bash
php artisan queue:failed
php artisan schedule:list
php artisan vk:monitor-dispatch
```

Не публикуйте payload задач/журналы или секреты. Задачи передают только ID записи и владельца, токен читается из БД непосредственно перед запросом. Удалённые аккаунты не обрабатываются. После деплоя `php artisan queue:restart` от пользователя приложения, systemd перезапустит workers. При отключении мониторинга выключите `VK_MONITOR_ENABLED` и обновите кеш конфигурации, при необходимости остановите оба worker через systemctl.

## 6. REG.RU DNS

В списке доменов или карточке нажмите «Обновить DNS» и выберите своё API-подключение REG.RU. Используются только операции чтения `domain/get_nss`, `zone/get_resource_records`; публичные A/AAAA — через системный DNS-резолвер. Разрешите исходящие HTTPS к `api.reg.ru`, `api.vk.com` и DNS к штатному резолверу сервера. Для REG.RU проверьте IP-ограничения API и права аккаунта. При недоступности внешней зоны покажутся NS и, если DNS разрешился, публичные IP. Полную зону чужого DNS-провайдера REG.RU не выдаёт. Публичный IP может принадлежать CDN/прокси и не показывает реальный хостинг; подсказка о DNS-провайдере основана только на NS. Обновление вручную, отдельные службы для DNS не нужны. Никаких изменений зоны/парковки у регистратора не производится.

Справочные материалы: [VK API schema](https://github.com/VKCOM/vk-api-schema), [REG.API 2](https://www.reg.ru/support/help/api2), [REG.RU Perl client](https://github.com/regru/regru-api-perl), [Laravel scheduling](https://laravel.com/docs/13.x/scheduling), [Laravel queues](https://laravel.com/docs/13.x/queues).

## Авторизация ВКонтакте через приложения (OAuth)

1. Сделайте резервную копию БД и сохраните существующий APP_KEY. Наложите дельту, выполните `php artisan migrate --force`, `php artisan optimize:clear`, `php artisan queue:restart` от пользователя приложения. Новых Composer/NPM-зависимостей нет.
2. Проверьте `APP_URL` (на рабочем сервере: `https://db.antilam.ru`), `APP_DEBUG=false`, HTTPS, `SESSION_SECURE_COOKIE=true`, `SESSION_SAME_SITE=lax`. Callback берётся из APP_URL: `https://db.antilam.ru/oauth/vk/callback`. Укажите точный адрес в настройках своего приложения VK. Убедитесь, что приложение действительно разрешает этот redirect URI. Не используйте чужие ID и секреты.
3. В «Социальные сети → Приложения ВКонтакте» добавьте любое количество приложений. Для старого выберите «Классический OAuth», его ID и нужную версию API (при необходимости 5.37). Для нового — «VK ID / PKCE». ID и тип авторизации после привязки токенов не меняются: создайте ещё одну запись приложения. Секретный и сервисный ключи необязательны для реализованных потоков; сохраняются зашифрованными. Scope можно редактировать вручную или заполнить известными разрешениями. Запрашивайте только необходимые права. VK может отклонить часть разрешений или весь запрос; смените scope в настройках приложения и повторите авторизацию. Старый implicit flow поддерживается только там, где ВК его разрешает. Для VK ID стандартные scope — `vkid.personal_info email phone`; права старого VK API не гарантируются.
4. В браузере войдите в нужный VK-аккаунт. В списке аккаунтов нажмите «Получить токен ВК», выберите приложение, подтвердите разрешения на сайте ВК. При запуске из карточки сверяется именно выбранный VK ID; при запуске из списка — создание или обновление существующего аккаунта по проверенному VK ID. У каждого аккаунта хранится один токен на запись приложения. Запуск второго процесса авторизации в той же сессии заменяет предыдущий незавершённый запрос. Срок ожидания callback — 10 минут; при ошибке начните заново.
5. В карточке аккаунта, раздел «Токены приложений», можно проверить, показать, выбрать основной, отключить автообновление или удалить токен. Старый токен в основной форме сохраняется отдельно. Не делайте VK ID основным для VK API-статистики, пока не проверите доступность необходимых методов. Статус VK ID подтверждает авторизацию через `user_info`, не наличие всех прав VK API. При ошибке статистики значения не обнуляются. Система не выполняет публикации, отправку сообщений и другие операции записи ВК.
6. Для фонового обновления включите `VK_MONITOR_ENABLED=true`, укажите `VK_REFRESH_BEFORE_MINUTES=10` (можно изменить). Фактический срок действия берётся из `expires_in`; `0`/отсутствие — срок неизвестен или не задан. При отсутствии refresh token или device ID повторная авторизация вручную. После отказа refresh с `invalid_grant`/`invalid_token` необходим повторный вход. При временной ошибке обновление повторяется не чаще чем раз в 5 минут. Ограничения `VK_TOKEN_CHECKS_PER_MINUTE` и интервал проверок сохраняются; при большом числе токенов увеличьте лимит в пределах возможностей API. Дополнительная служба systemd не нужна, используются действующие `vk-tokens` и `vk-stats`. Cron планировщика остаётся прежним.
7. На HS (путь проекта вашей установки) рабочие службы уже настроены. После миграции и сброса кэша проверьте `systemctl is-active digital-inventory-vk@vk-tokens.service digital-inventory-vk@vk-stats.service` и `journalctl -u digital-inventory-vk@vk-tokens.service -n 50 --no-pager`. Если workers не перезапустились после `queue:restart`, выполните `systemctl restart digital-inventory-vk@vk-tokens.service digital-inventory-vk@vk-stats.service` от root. Не запускайте workers от root.
8. Не логируйте URL callback с authorization code, тела POST callback, HTTP-тела VK, параметры SQL, Livewire и дампы с секретами. Классический token передаётся только в URL fragment и затем в same-origin POST с CSRF, fragment удаляется из адреса браузера. `state` проверяется, повторное использование запрещено. Не включайте HTTP-отладчики/Telescope на production. Веб-сервер должен исключать query string callback из access log (или отключить access log только для callback в конфигурации vhost); не отключайте остальное логирование и не копируйте логи с секретами в чат.
9. Формат резервных копий v6 включает приложения и связанные токены; v1–v5 по-прежнему восстанавливаются. Секреты включаются только в явно разрешённый защищённый экспорт; после восстановления проверяются заново. Refresh token может быть уже использован и потребовать нового входа. Защищайте APP_KEY и резервные архивы. Старое поле token остаётся в прежнем формате — не считайте его зашифрованным.

Документация: https://github.com/VKCOM/vkid-web-sdk (PKCE, exchange, refresh), https://github.com/VKCOM/vk-php-sdk (классический VK API и scopes). Реальные разрешения и работа callback требуют проверки с собственными приложениями.

### Диагностика HTTPS при авторизации ВК

Если `POST /oauth/vk/start` возвращает «Для OAuth требуется HTTPS», проверьте фактическое значение `config('app.url')`: контроллер проверяет HTTPS именно у callback, сформированного из APP_URL, а не у URL в адресной строке браузера.

```bash
php artisan tinker --execute='echo config("app.url"), PHP_EOL;'
```

Не публикуйте полный вывод конфигурации (он может содержать APP_KEY).

В `.env` задайте `APP_URL=https://ВАШ-ДОМЕН`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, `SESSION_SAME_SITE=lax`. Затем от пользователя приложения выполните `php artisan optimize:clear` и `php artisan queue:restart`. Если PHP CLI имеет версионное имя (например, `/usr/bin/php8.4`), используйте его вместо `php`.

Ссылки и формы внутри OAuth используют относительные маршруты, а публичный callback ВК — фиксированный APP_URL. Это предотвращает генерацию HTTP-ссылок в OAuth при HTTPS-терминации на прокси. HTTPS должен действительно обеспечиваться веб-сервером; перенаправляйте HTTP на HTTPS. Для остальных URL Laravel при необходимости настройте доверенные прокси по их реальным IP и передачу X-Forwarded-Proto от прокси. Не доверяйте всем клиентским заголовкам и не отключайте проверку HTTPS. См. https://laravel.com/docs/13.x/requests#configuring-trusted-proxies.
