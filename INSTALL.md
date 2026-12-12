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
