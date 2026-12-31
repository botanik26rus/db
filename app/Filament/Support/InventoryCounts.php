<?php

namespace App\Filament\Support;

use App\Models\User;
use App\Models\VkAccount;
use App\Services\Backups\BackupSchema;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;

final class InventoryCounts
{
    /** Counts use the portable entity registry, never unrestricted personal queries. */
    public static function forUser(User $owner): array
    {
        $resources = [];
        foreach (Filament::getPanel('admin')->getResources() as $resource) {
            $resources[$resource::getModel()] = $resource;
        }
        $cards = [];
        $icons = [
            'hestia_connections' => 'heroicon-o-key',
            'domain_registrars' => 'heroicon-o-building-office',
            'registrar_accounts' => 'heroicon-o-key',
            'domains' => 'heroicon-o-globe-alt',
            'email_accounts' => 'heroicon-o-envelope',
            'phone_numbers' => 'heroicon-o-credit-card',
            'persons' => 'heroicon-o-identification',
            'mobile_devices' => 'heroicon-o-device-phone-mobile',
            'mobile_device_slots' => 'heroicon-o-rectangle-stack',
            'telegram_accounts' => 'heroicon-o-user-circle',
            'telegram_communities' => 'heroicon-o-user-group',
            'telegram_bots' => 'heroicon-o-command-line',
            'ok_accounts' => 'heroicon-o-user-group',
            'ok_applications' => 'heroicon-o-key',
            'ok_account_tokens' => 'heroicon-o-lock-closed',
            'vk_accounts' => 'heroicon-o-user-group',
            'vk_account_groups' => 'heroicon-o-users',
            'vps_hosters' => 'heroicon-o-building-office-2',
            'vps_servers' => 'heroicon-o-server-stack',
            'vps_server_accounts' => 'heroicon-o-lock-closed',
            'cms_platforms' => 'heroicon-o-code-bracket',
            'websites' => 'heroicon-o-globe-alt',
            'website_accounts' => 'heroicon-o-users',
            'website_databases' => 'heroicon-o-circle-stack',
        ];
        foreach (BackupSchema::MODULES as $table => [$model, $label]) {
            if (! Gate::forUser($owner)->allows('viewAny', $model)) {
                continue;
            }
            $shared = in_array($table, BackupSchema::SHARED_TABLES, true);
            $query = $model::query();
            if (! $shared) {
                $query->where('user_id', $owner->getKey());
            }
            if ($table === 'vk_account_groups') $query->whereHas('account', fn ($query) => $query->ownedBy($owner));
            if (in_array($table,['telegram_bots','telegram_communities'],true)) $query->whereHas('account', fn ($query) => $query->ownedBy($owner));
            // Normal model scopes apply: deleted VK records are not included in the live count.
            $resource = $resources[$model] ?? null;
            $cards[$table] = [
                'label' => $label,
                'count' => $query->count(),
                'scope' => $shared ? 'Общий справочник' : 'Мои записи',
                'icon' => $icons[$table] ?? 'heroicon-o-circle-stack',
                'url' => $table !== 'ok_account_tokens' && $resource && $resource::hasPage('index') ? $resource::getUrl('index', panel: 'admin') : null,
            ];
            if ($table === 'vk_account_groups') $cards[$table]['scope'] = 'Группы моих аккаунтов · без корзины';
            if ($table === 'ok_accounts') {
                $cards[$table]['scope'] = 'Мои записи · без корзины';
                $cards['ok_trash'] = ['label'=>'Корзина Одноклассников','count'=>\App\Models\OkAccount::onlyTrashed()->ownedBy($owner)->count(),'scope'=>'Мои удалённые записи','icon'=>'heroicon-o-trash','url'=>null];
            }
            if ($model === VkAccount::class) {
                $cards[$table]['scope'] = 'Мои записи · без корзины';
                $cards['vk_trash'] = [
                    'label' => 'Корзина ВКонтакте', 'count' => VkAccount::onlyTrashed()->where('user_id', $owner->getKey())->count(),
                    'scope' => 'Мои удалённые записи', 'icon' => 'heroicon-o-trash', 'url' => null,
                ];
            }
        }
        if (Gate::forUser($owner)->allows('viewAny', User::class)) {
            $resource = $resources[User::class] ?? null;
            $cards['users'] = [
                'label' => 'Пользователи', 'count' => User::query()->count(), 'scope' => 'Администрирование',
                'icon' => 'heroicon-o-users', 'url' => $resource ? $resource::getUrl('index', panel: 'admin') : null,
            ];
        }
        return $cards;
    }

}
