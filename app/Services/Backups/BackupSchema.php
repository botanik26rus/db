<?php

namespace App\Services\Backups;

use App\Models\{Domain, DomainRegistrar, EmailAccount, EmailDomain, PhoneNumber, Person, MobileDevice, MobileDeviceSlot, RegistrarAccount, User, VkAccount, VpsHoster, VpsServer, VpsServerAccount, CmsPlatform, Website, WebsiteAccount, WebsiteDatabase, VkApplication, VkAccountToken, VkAccountGroup, OkAccount, OkApplication, OkAccountToken};
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class BackupSchema
{
    public const VERSION = 18;
    // Live login keys/temporary code challenges are technical security state, not portable data.
    public const TECHNICAL_TABLES = ['telegram_account_sessions'];
    public const TELEGRAM_V17_TABLES = ['telegram_api_settings','telegram_communities'];
    public const TELEGRAM_TABLES = ['telegram_accounts','telegram_bots'];
    public const OK_TABLES = ['ok_accounts','ok_applications','ok_account_tokens'];
    public const BROWSER_TABLES = ['website_accounts', 'website_databases', 'email_accounts', 'registrar_accounts', 'vps_hosters', 'vps_server_accounts', 'vk_accounts', 'phone_numbers'];
    public const VK_TASK_DEFAULTS = ['vk_accounts'=>['friend_token_policy'=>'auto','stats_auto_enabled'=>true], 'vk_account_tokens'=>['source'=>'oauth','permissions_mask'=>null,'permissions_checked_at'=>null,'permissions_error'=>null,'for_friends'=>null]];
    public const MONITOR_DEFAULTS = ['vk_accounts'=>['token_status'=>null,'token_checked_at'=>null,'token_error'=>null,'stats_checked_at'=>null,'stats_attempted_at'=>null,'stats_error'=>null,'vk_last_seen_at'=>null,'vk_online'=>null,'vk_screen_name'=>null,'vk_profile_status'=>null,'vk_photo_url'=>null], 'domains'=>['dns_nameservers'=>null,'dns_public_ips'=>null,'dns_records'=>null,'dns_zone_status'=>null,'dns_checked_at'=>null]];
    public const OAUTH_TABLES = ['vk_applications','vk_account_tokens'];
    public const WEBSITE_TABLES = ['cms_platforms', 'websites', 'website_accounts', 'website_databases'];
    public const SHARED_TABLES = ['domain_registrars', 'cms_platforms'];
    public const MOBILE_TABLES = ['persons', 'mobile_devices', 'mobile_device_slots'];
    public const MOBILE_NUMBER_DEFAULTS = ['type'=>'unknown', 'description'=>null, 'mobile_device_slot_id'=>null, 'adapter_id'=>null, 'contract_number'=>null, 'contract_signed_on'=>null, 'cabinet_url'=>null, 'person_id'=>null];
    public const VPS_TABLES = ['vps_hosters', 'vps_servers', 'vps_server_accounts'];
    // Parent tables must precede dependent tables. Explicit classification is intentional:
    // a new database column must not accidentally disclose a new secret.
    public const MODULES = [
        'hestia_connections' => [\App\Models\HestiaConnection::class, 'Подключения HestiaCP', ['label','panel_url'], ['access_key','secret_key'], []],
        'domain_registrars' => [DomainRegistrar::class, 'Регистраторы', ['name','website','api_driver'], [], []],
        'registrar_accounts' => [RegistrarAccount::class, 'Учётные записи регистраторов', ['domain_registrar_id','label', 'browser_enabled','browser_url','browser_login'], ['credentials','browser_password'], ['domain_registrar_id'=>'domain_registrars']],
        'domains' => [Domain::class, 'Домены', ['name','domain_registrar_id','registrar_account_id','external_service_id','external_state','external_service_type','external_subtype','external_uplink_id','registered_on','expires_on','api_synced_at', ...Domain::DNS_FIELDS], [], ['domain_registrar_id'=>'domain_registrars','registrar_account_id'=>'registrar_accounts']],
        'email_domains' => [EmailDomain::class, 'Почтовые домены', ['name','webmail_host','hestia_connection_id','hestia_user','hestia_status'], [], ['hestia_connection_id'=>'hestia_connections']],
        'email_accounts' => [EmailAccount::class, 'Электронная почта', ['login', 'browser_enabled','browser_url','email_domain_id','hestia_status'], ['password'], ['email_domain_id'=>'email_domains']],
        'persons' => [Person::class, 'Персоны', ['name','notes'], [], []],
        'mobile_devices' => [MobileDevice::class, 'Телефоны', ['name','notes'], [], []],
        'mobile_device_slots' => [MobileDeviceSlot::class, 'Слоты телефонов', ['mobile_device_id','slot_number','imei'], [], ['mobile_device_id'=>'mobile_devices']],
        'phone_numbers' => [PhoneNumber::class, 'SIM-карты и номера', ['number','operator','type','description','mobile_device_slot_id','adapter_id','contract_number','contract_signed_on','cabinet_url','person_id', 'browser_enabled','browser_url'], ['password'], ['mobile_device_slot_id'=>'mobile_device_slots','adapter_id'=>'phone_numbers','person_id'=>'persons']],
        'vk_accounts' => [VkAccount::class, 'Аккаунты ВКонтакте', ['vkid','username','login','email','desc','time','friends','friendsget','followers','price','mess','check_token','mobile','eros_rew','image','private_image','deleted_at','friend_token_policy','stats_auto_enabled', ...VkAccount::MONITOR_FIELDS, 'groups_synced_at', 'phone_number_id', 'browser_enabled','browser_url'], ['pass','token'], ['phone_number_id'=>'phone_numbers']],
        'vk_applications' => [VkApplication::class, 'Приложения ВК', ['name','client_id','mode','scope','api_version','notes'], ['client_secret','service_token'], []],
        'vk_account_tokens' => [VkAccountToken::class, 'Токены приложений ВК', ['vk_account_id','vk_application_id','auth_mode','source','requested_scope','granted_scope','permissions_mask','permissions_checked_at','permissions_error','for_friends','obtained_at','expires_at','refresh_attempted_at','refresh_error','status','checked_at','check_error','auto_refresh','is_primary'], ['access_token','refresh_token','device_id'], ['vk_account_id'=>'vk_accounts','vk_application_id'=>'vk_applications']],
        'vps_hosters' => [VpsHoster::class, 'Хостеры', ['name','website','email_account_id','login', 'browser_enabled','browser_url'], ['password'], ['email_account_id'=>'email_accounts']],
        'vps_servers' => [VpsServer::class, 'VPS-серверы', ['vps_hoster_id','name','country','city','ip_addresses','monthly_cost','currency','last_paid_on','notes'], [], ['vps_hoster_id'=>'vps_hosters']],
        'vps_server_accounts' => [VpsServerAccount::class, 'Доступы VPS', ['vps_server_id','login', 'browser_enabled','browser_url'], ['password'], ['vps_server_id'=>'vps_servers']],
        'cms_platforms' => [CmsPlatform::class, 'CMS и платформы', ['name','category'], [], []],
        'websites' => [Website::class, 'Сайты', ['domain_id','cms_platform_id','vps_hoster_id','vps_server_id','name','url','admin_url','platform_version','hosting_type','status','file_path','repository_url','started_on','notes'], [], ['domain_id'=>'domains','cms_platform_id'=>'cms_platforms','vps_hoster_id'=>'vps_hosters','vps_server_id'=>'vps_servers']],
        'website_accounts' => [WebsiteAccount::class, 'Пользователи сайтов', ['website_id','email_account_id','login','role','login_url','notes', 'browser_enabled','browser_url'], ['password'], ['website_id'=>'websites','email_account_id'=>'email_accounts']],
        'website_databases' => [WebsiteDatabase::class, 'Базы данных сайтов', ['website_id','name','engine','host','port','login','admin_url','notes', 'browser_enabled','browser_url'], ['password'], ['website_id'=>'websites']],
        'vk_account_groups' => [VkAccountGroup::class, 'Группы ВКонтакте', ['vk_account_id','vk_group_id','name','screen_name','group_type','visibility','members_count','group_role','activity','verified'], [], ['vk_account_id'=>'vk_accounts']],
        'ok_accounts' => [OkAccount::class, 'Аккаунты Одноклассников', ['legacy_id','okid','username','login','desc','time','friends','followers','image','price','eros_rew','legacy_is_del','has_phone','has_email','profile_checked_at','deleted_at'], ['pass','code'], []],
        'ok_applications' => [OkApplication::class, 'Приложения Одноклассников', ['name','client_id','application_key','scope','notes'], ['client_secret'], []],
        'ok_account_tokens' => [OkAccountToken::class, 'Токены Одноклассников', ['ok_account_id','ok_application_id','source','status','checked_at','check_error','expires_at','is_primary'], ['access_token','refresh_token','session_secret_key'], ['ok_account_id'=>'ok_accounts','ok_application_id'=>'ok_applications']],
        'telegram_accounts' => [\App\Models\TelegramAccount::class, 'Telegram-аккаунты', ['phone_number_id','email_account_id','name','username','telegram_id','profile_name','is_premium','notes'], ['cloud_password','local_passcode'], ['phone_number_id'=>'phone_numbers','email_account_id'=>'email_accounts']],
        'telegram_bots' => [\App\Models\TelegramBot::class, 'Telegram-боты', ['telegram_account_id','label','bot_id','name','username','description','short_description','api_status','checked_at','notes'], ['bot_token'], ['telegram_account_id'=>'telegram_accounts']],
        'telegram_api_settings' => [\App\Models\TelegramApiSetting::class, 'Настройки Telegram API', [], ['api_id','api_hash'], []],
        'telegram_communities' => [\App\Models\TelegramCommunity::class, 'Каналы и группы Telegram', ['telegram_account_id','peer_kind','peer_id','kind','title','username','role','synced_at','notes'], [], ['telegram_account_id'=>'telegram_accounts']],
    ];

    public static function nullableLink(string $table, string $field): bool
    {
        return ($table === 'telegram_accounts' && in_array($field,['email_account_id','phone_number_id'],true))
            || ($table === 'email_domains' && $field === 'hestia_connection_id')
            || ($table === 'ok_account_tokens' && $field === 'ok_application_id')
            || ($table === 'vk_accounts' && $field === 'phone_number_id')
            || ($table === 'email_accounts' && $field === 'email_domain_id')
            || ($table === 'websites' && in_array($field, ['domain_id','cms_platform_id','vps_hoster_id','vps_server_id'], true))
            || ($table === 'website_accounts' && $field === 'email_account_id')
            || ($table === 'domains' && $field === 'registrar_account_id')
            || ($table === 'vps_hosters' && $field === 'email_account_id')
            || ($table === 'phone_numbers' && in_array($field, ['mobile_device_slot_id','adapter_id','person_id'], true));
    }

    public static function columns(string $table, bool $secrets): array
    {
        [, , $fields, $protected] = self::MODULES[$table];
        return ['id', ...$fields, ...($secrets ? $protected : []), 'created_at','updated_at'];
    }

    public static function assertCoverage(): void
    {
        foreach (self::MODULES as $table => $module) {
            $expected = self::columns($table, true);
            if (! in_array($table, self::SHARED_TABLES, true)) {
                $expected[] = 'user_id';
            }
            $actual = Schema::getColumnListing($table);
            if (array_diff($actual, $expected) || array_diff($expected, $actual)) {
                throw new RuntimeException('Backup schema mismatch: '.$table);
            }
        }
        // A shared database can contain unrelated applications. Check this panel's
        // registered resource models, not every physical table on the connection.
        foreach (Filament::getPanel('admin')->getResources() as $resource) {
            $model = $resource::getModel();
            // Authentication/administration records are not portable personal data.
            if ($model === User::class) continue;
            $table = (new $model)->getTable();
            if ((self::MODULES[$table][0] ?? null) !== $model) {
                throw new RuntimeException('Unregistered personal backup module: '.$table);
            }
        }
    }
}
