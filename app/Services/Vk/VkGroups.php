<?php

namespace App\Services\Vk;

use App\Models\{User, VkAccount, VkAccountGroup, VkAccountToken};
use Illuminate\Support\Facades\{Cache, DB, Gate};

/** Read-only VK synchronization; never sends a group-management request. */
final class VkGroups
{
    private const PAGE_SIZE = 1000;
    private const MAX_PAGES = 20;
    private const MAX_GROUPS = 10000;

    public function __construct(private VkApi $api) {}

    public function tokens(VkAccount $account): array
    {
        $tokens = [];
        foreach ($this->entries($account)->with('application')->orderByDesc('is_primary')->orderBy('id')->get() as $entry) {
            $tokens[(string)$entry->id] = $entry->application->name.' · '.(VkAccountToken::SOURCES[$entry->source] ?? 'Токен')
                .($entry->is_primary ? ' · основной' : '')
                .($entry->permissions_mask !== null && ($entry->permissions_mask & 262144) ? ' · groups' : '');
        }
        if (filled($account->token)) $tokens['legacy'] = 'Старый токен аккаунта';
        return $tokens;
    }

    private function entries(VkAccount $account): \Illuminate\Database\Eloquent\Builder
    {
        return VkAccountToken::query()->ownedBy($account->user_id)->where('vk_account_id', $account->id)
            ->whereNotNull('access_token')->whereHas('application', fn ($query) => $query->ownedBy($account->user_id));
    }

    private function credential(VkAccount $account, string $choice, bool $lock = false): array
    {
        if ($choice === 'legacy') {
            $token = $account->token;
            $version = (string)config('vk_monitor.api_version');
        } else {
            if (!preg_match('/^[1-9][0-9]{0,17}$/D', $choice)) throw new VkApiException('no_groups_token');
            $query = $this->entries($account);
            if ($lock) $query->lockForUpdate();
            $entry = $query->find($choice);
            $application = $entry?->application()->ownedBy($account->user_id);
            if ($lock && $application) $application->lockForUpdate();
            $app = $application?->first();
            if (!$entry || !$app) throw new VkApiException('no_groups_token');
            $token = $entry->access_token;
            $version = (string)$app->api_version;
        }
        if (!is_string($token) || trim($token) === '') throw new VkApiException('no_groups_token');
        return [$token, $version];
    }

    public function refresh(User $owner, int $accountId, string $choice): int
    {
        $account = VkAccount::query()->ownedBy($owner)->findOrFail($accountId);
        Gate::forUser($owner)->authorize('update', $account);
        $lock = Cache::lock('vk-groups:'.$owner->id.':'.$accountId, 300);
        if (!$lock->get()) throw new VkApiException('groups_busy');
        try {
            [$token, $version] = $this->credential($account, $choice);
            $profile = $this->api->profile($token, false, $version);
            if (!$this->api->matches($account->vkid, $profile)) throw new VkApiException('account_mismatch');
            if (!empty($profile['deactivated'])) throw new VkApiException('vk_18',18);
            $rows = $this->fetch($token, $version);

            // Commit only a complete list, rechecking owner, account identity and credential.
            return DB::transaction(function () use ($owner, $accountId, $account, $choice, $token, $version, $rows): int {
                $current = VkAccount::query()->ownedBy($owner)->lockForUpdate()->findOrFail($accountId);
                Gate::forUser($owner)->authorize('update', $current);
                [$actual, $actualVersion] = $this->credential($current, $choice, true);
                if ($current->vkid !== $account->vkid || !hash_equals($token, $actual) || $version !== $actualVersion) throw new VkApiException('changed');
                $now = now();
                $current->groups()->ownedBy($owner)->delete();
                foreach (array_chunk($rows, 50) as $chunk) {
                    VkAccountGroup::query()->insert(array_map(fn (array $row) => $row + [
                        'user_id'=>$owner->id, 'vk_account_id'=>$current->id, 'created_at'=>$now, 'updated_at'=>$now,
                    ], $chunk));
                }
                $current->forceFill(['groups_synced_at'=>$now])->save();
                return count($rows);
            }, 3);
        } finally {
            $lock->release();
        }
    }

    private function fetch(#[\SensitiveParameter] string $token, string $version): array
    {
        $rows = [];
        $offset = 0;
        $total = null;
        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            // Avoid bursts on a single selected token. Stop, do not rotate or retry on VK errors.
            if ($page > 0) usleep(350000);
            $result = $this->api->call('groups.get', $token, [
                'extended'=>1, 'fields'=>'members_count,activity,verified,is_admin,admin_level,is_member,is_advertiser', 'count'=>self::PAGE_SIZE, 'offset'=>$offset,
            ], $version);
            $count = self::number($result['count'] ?? null);
            $items = $result['items'] ?? null;
            if ($count === null || !is_array($items) || !array_is_list($items) || count($items) > self::PAGE_SIZE) throw new VkApiException('unexpected_groups');
            if ($count > self::MAX_GROUPS) throw new VkApiException('groups_limit');
            if ($total !== null && $count !== $total) throw new VkApiException('groups_changed');
            $total = $count;
            if ($offset + count($items) > $total || ($offset < $total && !$items)) throw new VkApiException('unexpected_groups');
            foreach ($items as $item) {
                if (!is_array($item)) throw new VkApiException('unexpected_groups');
                $row = self::normalize($item);
                if (isset($rows[$row['vk_group_id']])) throw new VkApiException('groups_changed');
                $rows[$row['vk_group_id']] = $row;
            }
            $offset += count($items);
            if ($offset === $total) return array_values($rows);
        }
        throw new VkApiException('groups_limit');
    }

    private static function number(mixed $value): ?int
    {
        return (is_int($value) || is_string($value)) && preg_match('/^(0|[1-9][0-9]{0,17})$/D',(string)$value) ? (int)$value : null;
    }

    private static function flag(mixed $value): ?bool
    {
        return match ($value) { 0, '0', false=>false, 1, '1', true=>true, default=>null };
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? mb_substr(trim($value),0,255) : null;
    }

    private static function normalize(array $item): array
    {
        $id = self::number($item['id'] ?? null);
        $name = self::text($item['name'] ?? null);
        if (!$id || $name === null) throw new VkApiException('unexpected_groups');
        $admin = self::flag($item['is_admin'] ?? null);
        $member = self::flag($item['is_member'] ?? null);
        $advertiser = self::flag($item['is_advertiser'] ?? null);
        $role = match (self::number($item['admin_level'] ?? null)) {
            1=>'moderator', 2=>'editor', 3=>'administrator',
            default=>match (true) { $admin === true=>'manager', $advertiser === true=>'advertiser', $admin === false && $member !== false=>'member', default=>null },
        };
        $screen = self::text($item['screen_name'] ?? null);
        return [
            'vk_group_id'=>$id, 'name'=>$name,
            'screen_name'=>$screen !== null && preg_match('/^[A-Za-z0-9_.-]+$/D',$screen) ? $screen : null,
            'group_type'=>is_string($item['type'] ?? null) && isset(VkAccountGroup::TYPES[$item['type']]) ? $item['type'] : null,
            'visibility'=>match (self::number($item['is_closed'] ?? null)) { 0=>'open', 1=>'closed', 2=>'private', default=>null },
            'members_count'=>self::number($item['members_count'] ?? null), 'group_role'=>$role,
            'activity'=>self::text($item['activity'] ?? null), 'verified'=>self::flag($item['verified'] ?? null),
        ];
    }

    public static function errorLabel(VkApiException $error): string
    {
        return match ($error->reason) {
            'no_groups_token'=>'Выберите действующий пользовательский токен ВК с доступом к группам.',
            'groups_busy'=>'Обновление этого аккаунта уже выполняется.',
            'account_mismatch'=>'Токен не принадлежит выбранному аккаунту.',
            'groups_changed'=>'Состав групп изменился во время загрузки. Повторите обновление.',
            'groups_limit'=>'Превышен безопасный предел загрузки групп за один запрос обновления.',
            'unexpected_groups'=>'ВКонтакте вернул неполный или неожиданный список групп.',
            'changed'=>'Аккаунт или токен изменился во время загрузки.',
            'vk_7','vk_15','vk_203'=>'Нет доступа к сообществам. Проверьте права groups и тип токена (VK '.$error->apiCode.').',
            default=>VkFriendRequests::reasonLabel($error->reason),
        };
    }
}
