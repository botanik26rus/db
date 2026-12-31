# База цифровых данных / Digital Inventory

Chrome CRX3 / автоматические обновления: [CHROME-UPDATES.md](CHROME-UPDATES.md).

[Русский](#русский) · [English](#english)

## Русский

### О проекте

Многопользовательская система учёта, организации и хранения цифровых данных с самостоятельным размещением (self-hosted). Это не просто менеджер паролей: записи представляют самостоятельные сущности и могут связываться друг с другом. Например, домен связан с учётной записью регистратора, VPS — с хостером, SIM-карта — с телефоном, его слотом и владельцем. Цель — централизовать учёт цифровых ресурсов и инфраструктуры без зависимости от стороннего облачного сервиса.

Проект развивается с учётом практических задач управления цифровыми ресурсами и инфраструктурой. Он публично доступен для самостоятельного использования на условиях [лицензии](LICENSE), без коммерческого использования без отдельного разрешения.

### Текущие возможности

- Доменные имена, регистраторы и учётные записи регистраторов; импорт и обновление доменов через REG.RU.
- Учёт аккаунтов ВКонтакте: поиск по VK ID, имени, email, логину/телефону и короткому адресу, сортировка и фильтр статуса токена, ручная проверка из списка.
- Электронная почта, телефоны и их слоты с IMEI, физические SIM, eSIM, виртуальные номера, адаптеры eSIM с профилями и персоны.
- Хостеры, VPS-серверы, IP-адреса, серверные доступы и сроки оплаты.
- Сайты: домены, CMS и платформы, размещение, пользователи и базы данных с зашифрованными паролями; ручной импорт веб-доменов из HestiaCP для одного или всех пользователей панели, сохранённые зашифрованные подключения в разделе «Интеграции → Подключения HestiaCP».
- Многопользовательская панель с разграничением доступа к записям пользователей и общими справочниками.
- Экспорт Excel с гиперссылками и связями, JSON и ZIP; восстановление из JSON/ZIP. Секреты включаются в ZIP при выбранном режиме; пароль архива необязателен. Незащищённый архив с секретами требует осторожного хранения.
- Единый адаптивный интерфейс на Filament, светлая и тёмная темы.

- Telegram: учёт аккаунтов с обязательным существующим номером и необязательной почтой, облачным паролем и локальным кодом-паролем; боты с зашифрованным токеном BotFather, загрузкой сведений из API и резервным копированием.

### Безопасность

Новые пароли сторонних сервисов и секреты интеграций хранятся с шифрованием Laravel. Пароли входа в панель хешируются. Унаследованные секреты ВКонтакте пока не переведены на новый стандарт. Сохраняйте резервные копии базы и ключ `APP_KEY` отдельно в защищённом месте; используйте HTTPS и закрывайте доступ к `.env`, журналам и непубличным каталогам. Не публикуйте конфиденциальные данные и не считайте шифрование базы защитой от полного компрометирования сервера.

### Установка

**В разработке.** Проект находится в активной разработке. Полная инструкция по чистой установке, проверке исходных миграций и настройке production будет опубликована после проверки. Для обновлений существующей установки используйте совместимые миграции и предварительную резервную копию. Технологии: PHP 8.4, Laravel 13, Filament 5.

### Лицензия

[LICENSE](LICENSE): некоммерческое использование; коммерческое — с отдельного письменного разрешения правообладателя. Сторонние компоненты сохраняют собственные лицензии.

---

## English

### About the project

A multi-user, self-hosted system for tracking, organizing, and storing digital data. It is not just a password manager: records are independent entities with meaningful relationships. A domain can reference a registrar account, a VPS can reference its hosting provider, and a SIM can reference a phone, its slot, and its holder. The goal is to centralize the management of digital resources and infrastructure without depending on an external cloud service.

The project is being developed around practical digital resource and infrastructure management needs. It is publicly available for self-hosted use under the [license](LICENSE); commercial use requires separate permission.

### Current features

- Domains, registrars, and registrar accounts; domain import and refresh through REG.RU.
- VK account inventory: search by VK ID, name, email, login/phone and screen name; sort and filter token status, and check a token directly from the list.
- Email accounts, phones and slots with IMEI, physical SIMs, eSIM profiles, virtual numbers, eSIM adapters with profiles, and persons.
- Hosting providers, VPS servers, IP addresses, server credentials, and payment dates.
- Websites: domains, CMS/platforms, hosting, user accounts and databases with encrypted passwords; manual web-domain import from HestiaCP for one or all panel users, with encrypted saved connections.
- Multi-user panel with owner-scoped records and shared reference data.
- Excel export with hyperlinks and relationships, JSON and ZIP export, and JSON/ZIP restore. Secrets are included in ZIP only in the selected mode; an archive password is optional. Unencrypted archives containing secrets must be stored carefully.
- Unified responsive Filament interface with light and dark themes.

- Telegram: account inventory with a required existing phone number, optional email, encrypted two-step verification password and local passcode; bots with encrypted BotFather tokens, read-only API profile updates, and backups.

### Security

New third-party passwords and integration secrets use Laravel encryption. Panel authentication passwords are hashed. Legacy VK secrets have not yet been migrated to the new storage standard. Keep database backups and `APP_KEY` separately in secure storage, use HTTPS, and restrict access to `.env`, logs, and non-public directories. Never publish confidential information. Database encryption does not protect against full server compromise.

### Installation

**Work in progress.** The project is under active development. Complete clean-install instructions, legacy migration checks, and production configuration guidance will be published after verification. For existing installations, use compatible migrations and back up your data first. Stack: PHP 8.4, Laravel 13, Filament 5.

### License

[LICENSE](LICENSE): non-commercial use; commercial use requires separate written permission from the copyright holder. Third-party components retain their own licenses.

### Фоновый мониторинг / Background monitoring

Проверка токенов ВКонтакте, обновление статистики и получение DNS REG.RU. Инструкция по настройке очередей, cron и systemd: [INSTALL.md](INSTALL.md). / VK token checks, profile statistics and REG.RU DNS snapshots; see [INSTALL.md](INSTALL.md) for queue and scheduler setup.

### Приложения и OAuth ВКонтакте / VK applications and OAuth

В разделе «Социальные сети → Приложения ВКонтакте» можно хранить несколько приложений с отдельными ID, ключами, режимом Classic OAuth или VK ID (PKCE) и собственными разрешениями. Кнопка «Получить токен ВК» открывает выбор приложения, после согласия пользователя создаёт или обновляет запись по VK ID в пределах владельца. Старый токен сохраняется; основной для мониторинга выбирается отдельно. Токены приложений и ключи зашифрованы. Срок действия задаёт ВК; VK ID автоматически обновляется через очередь `vk-tokens`, когда провайдер выдал refresh token. Совместимость с VK API и права зависят от типа приложения. Classic использует автоматический callback панели. ВК может отклонить `messages` с этим callback (`invalid_scope`); в таком случае исключите это право из scope. Для VK ID дополнительные scope доступны для выбора, но выдача не гарантируется. Фактически возвращённый scope виден в токенах. См. INSTALL.md.

Multiple VK applications can be registered independently (classic OAuth or VK ID with PKCE). Authorize the currently signed-in VK account with the chosen app; each account can retain tokens for several apps. New secrets are encrypted, legacy tokens remain unchanged, and the primary monitoring token can be selected explicitly. VK ID refresh is handled by the existing token worker where supported. Classic OAuth uses the automatic panel callback. VK may reject `messages` with this callback (`invalid_scope`); remove that permission from the requested scope if necessary. Extra VK API scopes may be requested for VK ID where supported; granted scope is shown separately. See INSTALL.md for setup and limitations.

В списке приложений ВК отображаются признаки наличия защищённого и сервисного ключей без раскрытия значений; действие «Показать ключи» открывает оба сохранённых ключа с раздельным копированием. Опциональный фоновый автоприём входящих заявок для явно разрешённых владельцев использует существующую очередь `vk-stats` и официальный VK API; пропускает заблокированные/удалённые профили и приостанавливается при ограничениях API. По умолчанию отключён, настройка в INSTALL.md. Явные ошибки номера (146) и подтверждения телефона (3301) показываются в статусе автоприёма; для проверенного аккаунта при ошибке чтения/принятия заявок снимается существующий флаг подтверждения телефона, токен не аннулируется.

The application list shows key presence; the owner can explicitly reveal and copy each stored key. Optional incoming friend request acceptance pauses on VK restrictions. Phone-related API errors 146 and 3301 are distinguished, and the existing phone-confirmation flag is cleared for verified account-level request failures. See INSTALL.md.

### VK: способы авторизации и статус автоприёма / VK authentication and friend-request status

Тип авторизации приложения можно менять без изменения существующих токенов. Каждый токен хранит исходный способ получения и запрошенные права (для старых токенов исходный список неизвестен). Повторное получение OAuth-токена для той же пары аккаунт/приложение заменяет только OAuth-запись, не перенесённый и не ручной токен. Статус автоприёма — иконка с русской подсказкой. Расширенные права VK ID зависят от разрешений VK; передача scope не гарантирует выдачу. Резервные копии v8 поддерживают v1–v7.

Application mode can be changed without modifying existing tokens. Each token records its original authentication mode and requested scopes (unknown for older tokens). Reauthorization of the same account/application replaces only its OAuth token, not migrated or manually entered tokens. Friend-request status is an icon with a Russian tooltip. Extended VK ID scopes are provider-controlled. Backup v8 supports restoring v1–v7.


### Единый список токенов ВК / Unified VK tokens

При миграции старые токены владельца приложения с внутренним ID 1, названием «Основной» и режимом Classic переносятся в зашифрованные записи, без перезаписи OAuth-токенов. Если приложение не соответствует условиям или принадлежит другому владельцу, исходное поле сохраняется; его можно перенести вручную в своём аккаунте. В разделе «Токены» доступны ручное добавление Classic, проверка маски `account.getAppPermissions`, список прав, выбор основного токена для статистики и отдельного токена автоприёма. В карточке аккаунта можно отключить статистику или автоприём, включить автоматический выбор или использовать только назначенный токен. Ошибка выбранного токена не вызывает переключение. VK ID допускается к автоприёму только при подтверждённом праве friends и остальных существующих проверках. Глобальные ограничения и паузы сохранены.

Legacy tokens belonging to the owner of the application with internal ID 1, name “Основной”, and Classic mode are migrated to encrypted entries without replacing OAuth tokens. Unmatched legacy values are preserved and may be moved manually. The Tokens section supports manual Classic tokens, checking the permission mask, displaying permissions, and separate token selection for statistics and friend requests. Each account can disable automatic statistics or friend requests; a specifically selected token is never silently replaced. VK ID must have a verified friends permission before acceptance. Existing rate limits and pauses remain in place.


## Почтовые ящики Chrome / Chrome mailboxes

В разделе «Электронная почта → Почтовые домены» задаётся домен ящика и хост веб-почты без протокола. В карточке ящика выбираются домен, логин и пароль. Старые адреса автоматически распределяются по доменам, пароли и связи сохраняются. Расширение Manifest V3 (`extensions/chrome/`) версии 1.3.0 подбирает только почтовые ящики по точному хосту и порту (HTTP/HTTPS), заполняет только HTTPS и использует текущую сессию панели. Форма не отправляется автоматически. Backup v10 поддерживает v1–v9. Время интерфейса МСК, БД UTC. Токены ВК можно удалять локально без отзыва.

The Chrome extension 1.3.0 matches mailboxes only, using the webmail host configured on each email domain. Both HTTP and HTTPS are matched; credential filling requires HTTPS. Existing mailboxes are grouped by their address domains. The current panel session is reused, and forms are never auto-submitted. Backup v10 supports v1–v9; UI time remains Moscow time, storage UTC. VK tokens can be deleted locally without remote revocation.

### Группы ВКонтакте / VK communities

В карточке аккаунта ВКонтакте вкладка «Группы» хранит последний успешно полученный список сообществ с названием, ссылкой на VK, числом участников, ролью, типом, доступом, тематикой и доступными дополнительными сведениями. «Обновить группы» выполняет только чтение `users.get` и `groups.get` с выбранным пользовательским токеном; права и доступ определяет ВКонтакте. Если запрос не завершился успешно, старый список сохраняется. Роли и показатели, которые API не сообщил, не угадываются. Операций изменения сообществ и фонового обновления нет. Формат резервных копий v11 включает группы и поддерживает v1–v10.

The account's Groups tab stores the last successful VK community list with name, link, member count, account role, type, visibility and activity. Manual refresh uses the selected user token and read-only `users.get` / `groups.get`; unknown values remain unknown and errors retain the old list. No community write operations or automatic refresh are added. Backup v11 restores versions 1–10.

**Уточнение ролей и компактная панель.** Если расширенный ответ ВК не содержит роли, выполняются только читающие запросы с фильтрами moder/editor/admin. При отказе VK точная роль может оставаться неизвестной. VK ID в списке аккаунтов открывает профиль в новой вкладке. Единая адаптивная тема уменьшает отступы и высоту элементов, сохраняя сенсорные размеры и прокрутку таблиц; формы ограничены по ширине на сверхшироких экранах.

**Role resolution and compact layout.** When the expanded VK response omits role information, read-only moder/editor/admin filters resolve it when supported. VK IDs link to profiles in a new tab. Responsive compact styling preserves touch targets and table scrolling on narrow and ultrawide displays.


**Скачивание Chrome и восстановление загрузки групп (v3).** Внизу бокового меню доступно «Расширение Chrome» с текущей версией из `extensions/chrome/manifest.json`. ZIP формируется при скачивании из файлов расширения и не содержит данных панели. При противоречивом или неполном расширенном ответе групп приложение отдельно проверяет список ID и запрашивает сведения через `groups.getById`; повторяющиеся ID сверяются второй выборкой. Если VK не сообщает название подтверждённого сообщества, оно остаётся в списке под своим ID. При противоречивом списке ID старый снимок сохраняется.

**Chrome downloads and VK group recovery (v3).** The sidebar footer shows the installed Chrome extension version from `extensions/chrome/manifest.json`; the downloadable ZIP is built from the extension's distributable source files only. Incomplete or inconsistent expanded community responses trigger an ID-based recovery with `groups.getById`; duplicate IDs are verified against a second listing. Verified IDs remain visible if their names are unavailable; inconsistent membership lists never replace the previous snapshot.

### Взаимные связи и локальный номер ВК / Reciprocal relationships and local VK phone

В профиле ВК можно выбрать собственный номер из реестра SIM/номеров. Это необязательная локальная связь, не запрос к ВКонтакте и не изменение поля логина или признака подтверждения телефона. В карточке номера видно все связанные аккаунты, включая корзину; несколько аккаунтов могут ссылаться на один номер. Удаление номера отвязывает аккаунты без их удаления. При очистке номера сначала снимите связи. Обратные вкладки показывают также SIM персоны, профили адаптера eSIM, ящики почтового домена, хостеры и учётные записи сайтов почтового ящика, домены и подключения регистратора, сайты CMS и токены приложения ВК. Личные записи в общих справочниках ограничены текущим пользователем. Карточка связанной записи открывается по ссылке. Backup v12 переносит связь и принимает v1–v11.

The VK profile can link to an existing owned phone number in the local inventory, independently of VK's login and phone verification. The number lists linked VK accounts, including trashed ones; deleting the number clears the relationship without deleting accounts. Reverse tabs also expose the existing SIM, adapter, mail domain, hosting, website account, registrar, CMS and VK application relationships. Shared reference views show only the signed-in user's private records. Backup v12 preserves and remaps the connection, and accepts v1–v11.

**Chrome 1.4.0.** Общее разрешение HTTP/HTTPS подтверждается при обновлении; новые адреса веб-почты распознаются автоматически. Внедрение только на совпадающем origin, пароль только по явному действию на HTTPS.

**Chrome 1.3.0.** Выбор почтового ящика и заполнение настоящей формы входа происходят непосредственно на странице разрешённого сайта. В меню Chrome остаются подключение, разрешения, проверка и повторный показ. Автоматический показ требует однократного предоставления доступа к соответствующему хосту. Пароли подставляются только после явного выбора на HTTPS, форма не отправляется автоматически. Серверный API v2 не меняется.

**Chrome 1.3.0.** The account picker is now exclusively on the permitted webmail page, beside the sign-in form. The toolbar popup only manages connection, permissions and reopening the picker. Automatic display requires one-time host permission; HTTPS and explicit selection remain mandatory for filling. No automatic submit or API change.

### Одноклассники / Odnoklassniki

В «Социальные сети» добавлены аккаунты и приложения OK REST API. Токены управляются на вкладках обеих карточек: ручное добавление, проверка, обновление профиля, выбор основного, раскрытие секретов, редактирование и локальное удаление. Отдельный ресурс токенов скрыт из меню. Данные прежней таблицы `ok_acc` при миграции копируются к пользователю ID 1 (или явно заданному `DB_LEGACY_OWNER_ID`), пароли, коды и токены шифруются, исходная таблица остаётся нетронутой. `is_del != 0` переносится в корзину, исходный ID сохраняется как `legacy_id`. Перенесённый токен не привязывается к неизвестному приложению автоматически. На вкладке «Токены» укажите приложение и при необходимости `session_secret_key`, проверьте токен и выберите основной. Проверка личности и обновление профиля используют читающие официальные методы OK REST; недоступные поля не заменяются нулями. Новый вход VK ID не означает получение совместимого токена OK REST; получение и обмен через классический OAuth доступны по явному действию для совместимых приложений; автоматические фоновые операции не добавлены. Backup v13 включает модуль и поддерживает v1–v12. Подробности в INSTALL.md.

The Social Networks menu adds OK accounts and REST applications with shared token management tabs. The standalone token resource is hidden from navigation. Both tabs support manual addition, verification, profile refresh, primary selection, authorized secret reveal, editing and local deletion. Migration copies legacy `ok_acc` rows to user ID 1 (or the explicit `DB_LEGACY_OWNER_ID`), encrypts secrets, retains the source table and maps non-zero `is_del` to trash. Imported tokens are not silently assigned to an unknown app. Manual token verification and profile refresh use official read-only OK REST methods. VK ID sign-in is not assumed to produce a compatible REST token; classic OAuth acquisition and refresh are available by explicit action for compatible existing apps; no automatic background operations. Backup v13 includes the module and restores v1–v12.

**Исправление переноса OK (v2).** Исходные пустые и повторяющиеся OK ID сохраняются без объединения или удаления; отдельный legacy_id определяет каждую строку. Миграция 100050 снимает уникальность OK ID для наследованных данных, обычная форма запрещает создание новых повторов. / Legacy blank and duplicate OK IDs are preserved as separate rows; ordinary manual creation still rejects duplicate IDs.

**OK v5.** Проверка и обновление профиля доступны с любым выбранным токеном; основной необязателен. Форма редактирования показывает наличие секретов без их раскрытия, проверка уточняет недостающие данные. / Any selected token can be checked or used for profile refresh; marking a primary token is optional. Edit forms show secret presence without disclosure and checks identify missing credentials.

**OK v6.** Получение нового OK REST токена через классический OAuth для совместимых приложений, явный обмен сохранённого refresh token и продление долгой сессии через auth.touchSession. Полученный токен проверяется подписанным users.getLoggedInUser до сохранения, при новом входе создаётся отдельная строка. Современный вход VK ID не считается подтверждением совместимости с OK REST. Переносимый backup v13 без изменений схемы. / Classic OAuth compatibility for existing apps, explicit refresh-token exchange and verified 30-day extension. No background jobs or VK ID token substitution; new tokens are verified before storage.

### Импорт почты HestiaCP

В «Контактные данные → Электронная почта / Почтовые домены» доступно одно действие импорта доменов и ящиков. Используются сохранённые подключения из «Интеграции». Профиль API должен разрешать `v-list-users,v-list-web-domains,v-list-mail-domains,v-list-mail-accounts`. Импорт только читает API; все запросы завершаются до транзакции. Существующие пароли и адреса веб-почты сохраняются, новые ящики получают пустой зашифрованный пароль. Записи, отсутствующие в успешно полученном списке своего подключения, отмечаются, но не удаляются. Конфликт домена между подключениями пропускается. Формат резервных копий v15, восстановление v14 и более ранних через последовательное обновление. Требуется `php artisan migrate --force`.

**Chrome 1.5.0.** API v3: автоматический выбор учётных записей веб-почты, сайтов, VK и OK; заполнение только по явному действию на HTTPS. Обновить сервер и расширение вместе.

Chrome 1.5.1: исправлено сопоставление адресов VK и проверка наличия паролей; ошибка расшифровки выявляется при заполнении.


### Telegram MTProto / Telegram MTProto

Для каждого пользователя панели одна защищённая пара API ID/API Hash, отдельные сессии Telegram-аккаунтов, ручной запуск автоматического импорта собственных ботов, каналов и групп с ролью. Импорт не отправляет сообщения, не изменяет удалённые записи и не загружает историю. Сессии зашифрованы и не включаются в переносимый персональный backup. Для Python/Telethon и миграций см. INSTALL.md.

Each panel owner can configure one encrypted API ID/API hash for their Telegram accounts, authorize accounts individually, and manually trigger import of owned bots, channels and groups with membership roles. No messages are sent, remote records modified or history downloaded. Live sessions are encrypted and excluded from portable personal backups. See INSTALL.md for the Python/Telethon dependency and migrations.
