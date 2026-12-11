<?php

namespace App\Services\Backups;

use App\Models\{Domain, DomainRegistrar, EmailAccount, PhoneNumber, RegistrarAccount, User, VkAccount};
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class BackupSchema
{
    public const VERSION = 1;
    // Parent tables must precede dependent tables. Explicit classification is intentional:
    // a new database column must not accidentally disclose a new secret.
    public const MODULES = [
        'domain_registrars' => [DomainRegistrar::class, 'Регистраторы', ['name','website','api_driver'], [], []],
        'registrar_accounts' => [RegistrarAccount::class, 'Учётные записи регистраторов', ['domain_registrar_id','label'], ['credentials'], ['domain_registrar_id'=>'domain_registrars']],
        'domains' => [Domain::class, 'Домены', ['name','domain_registrar_id','registrar_account_id','external_service_id','external_state','external_service_type','external_subtype','external_uplink_id','registered_on','expires_on','api_synced_at'], [], ['domain_registrar_id'=>'domain_registrars','registrar_account_id'=>'registrar_accounts']],
        'email_accounts' => [EmailAccount::class, 'Электронная почта', ['login'], ['password'], []],
        'phone_numbers' => [PhoneNumber::class, 'Телефонные номера', ['number','operator'], [], []],
        'vk_accounts' => [VkAccount::class, 'Аккаунты ВКонтакте', ['vkid','username','login','email','desc','time','friends','friendsget','followers','price','mess','check_token','mobile','eros_rew','image','private_image','deleted_at'], ['pass','token'], []],
    ];

    public static function columns(string $table, bool $secrets): array
    {
        [, , $fields, $protected] = self::MODULES[$table];
        return ['id', ...$fields, ...($secrets ? $protected : []), 'created_at','updated_at'];
    }

    public static function assertCoverage(): void
    {
        foreach (self::MODULES as $table => $module) {
            $expected = self::columns($table, true);
            if ($table !== 'domain_registrars') {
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
