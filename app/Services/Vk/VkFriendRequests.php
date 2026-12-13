<?php

namespace App\Services\Vk;

use App\Models\{VkAccount, VkAccountToken};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\{Cache, DB};

final class VkFriendRequests
{
    public const PAUSE_KEY = 'vk-friend-requests:pause';
    public const CURSOR_KEY = 'vk-friend-requests:cursor';
    public const PAGE_SIZE = 50;

    public function __construct(private VkApi $api) {}

    public static function owners(): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn ($id) => ctype_digit(trim($id)) ? (int)trim($id) : 0,
            explode(',', (string)config('vk_monitor.friend_requests_owner_ids'))
        ), fn ($id) => $id > 0)));
    }

    public static function enabled(): bool
    {
        return config('vk_monitor.enabled') && config('vk_monitor.friend_requests_enabled') && self::owners() !== [];
    }

    public static function eligible(): Builder
    {
        return VkAccount::query()->whereIn('user_id', self::owners())->where(function (Builder $q) {
            $q->where(function (Builder $legacy) {
                $legacy->where('token_status', 'valid')->where('check_token', true)
                    ->whereNotNull('token')->where('token', '!=', '')
                    ->whereDoesntHave('oauthTokens', fn ($t) => $t->where('is_primary', true));
            })->orWhereHas('oauthTokens', function (Builder $t) {
                $t->whereColumn('vk_account_tokens.user_id', 'vk_accounts.user_id');
                self::validEntries($t);
            });
        });
    }

    private static function validEntries(Builder $query): Builder
    {
        return $query->where('status', 'valid')->whereNotNull('access_token')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->whereHas('application', fn ($q) => $q->whereColumn('vk_applications.user_id', 'vk_account_tokens.user_id')->where('mode', 'classic'));
    }

    public static function key(int $ownerId, int $accountId): string
    {
        return 'vk-friend-requests:'.$ownerId.':'.$accountId;
    }

    public static function statusLabel(VkAccount $account): string
    {
        if ($account->trashed() || !self::enabled() || !in_array((int)$account->user_id, self::owners(), true)) return 'Выключено';
        $result = Cache::get(self::key($account->user_id, $account->id).':result', []);
        $status = $result['status'] ?? null;
        // Preserve the affected account's specific error even during the global pause.
        if ($phone = self::phoneLabel($status)) return $phone;
        if (Cache::has(self::PAUSE_KEY)) {
            $reason = Cache::get(self::PAUSE_KEY);
            return 'Пауза ВК: '.(self::phoneLabel($reason) ?? $reason);
        }
        return match ($status) {
            null => 'Ожидает проверки',
            'accepted' => 'Заявка принята',
            'no_requests' => 'Нет заявок на проверенной странице',
            'skipped' => 'Нет подходящих заявок на странице',
            'no_token' => 'Нет подходящего токена',
            'account_mismatch' => 'Профиль не подтверждён',
            'changed' => 'Данные изменились',
            'disabled' => 'Приостановлено',
            default => 'Ошибка: '.$status,
        };
    }

    private static function phoneLabel(?string $status): ?string
    {
        return match ($status) {
            'phone_missing' => 'Номер телефона не указан (VK 146)',
            'phone_validation_required' => 'Требуется подтверждение телефона (VK 3301)',
            default => null,
        };
    }

    public static function interval(): int
    {
        return max(5, min(1440, (int)config('vk_monitor.friend_requests_interval_minutes', 15)));
    }

    private function entry(VkAccount $account): ?VkAccountToken
    {
        // Prefer a valid primary classic token, but do not switch monitoring tokens.
        // Unknown grant is allowed to be checked by the API; explicit absence of friends is not.
        return self::validEntries($account->oauthTokens()->getQuery()->ownedBy($account->user_id))
            ->with('application')->orderByDesc('is_primary')->orderBy('id')->get()->first(function (VkAccountToken $entry) {
                if (!filled($entry->access_token)) return false;
                $scope = $entry->granted_scope;
                if (!filled($scope)) return true;
                return in_array('friends', preg_split('/[\s,]+/', trim($scope), -1, PREG_SPLIT_NO_EMPTY), true);
            });
    }

    public function run(int $ownerId, int $accountId): string
    {
        if (!self::enabled() || Cache::has(self::PAUSE_KEY)) return 'disabled';
        $account = self::eligible()->ownedBy($ownerId)->find($accountId);
        if (!$account) return 'no_token';
        $entry = $this->entry($account);
        $legacy = !$account->primaryOauthToken() && $account->check_token && $account->token_status === 'valid';
        $token = $entry ? $entry->access_token : ($legacy ? $account->token : null);
        if (!filled($token)) return 'no_token';
        $version = $entry?->application?->api_version;
        $key = self::key($ownerId, $accountId);

        // Read a fresh incoming page each time; only a numeric offset is cached, never applicant IDs.
        $offset = max(0, (int)Cache::get($key.':offset', 0));
        $profile = $this->api->profile($token, false, $version);
        if (!$this->api->matches($account->vkid, $profile) || !empty($profile['deactivated'])) return 'account_mismatch';
        $requests = $this->withPhoneTracking($account, $entry, fn () => $this->api->call('friends.getRequests', $token, [
            'out'=>0, 'suggested'=>0, 'need_viewed'=>1, 'need_mutual'=>0, 'extended'=>0, 'offset'=>$offset, 'count'=>self::PAGE_SIZE,
        ], $version));
        $items = $requests['items'] ?? null;
        $count = $requests['count'] ?? null;
        if (!is_array($items) || !is_int($count) || $count < 0 || count($items) > self::PAGE_SIZE) throw new VkApiException('unexpected_requests');
        $ids = array_values(array_unique(array_filter($items, fn ($id) => is_int($id) && $id > 0 && $id !== (int)$profile['id'])));
        $next = $offset + count($items) < $count && $items !== [] ? $offset + count($items) : 0;
        if (!$ids) {
            Cache::put($key.':offset', $next, now()->addDay());
            return 'no_requests';
        }
        $users = $this->api->call('users.get', $token, [
            'user_ids'=>implode(',', $ids), 'fields'=>'blacklisted,blacklisted_by_me,friend_status',
        ], $version);
        foreach ($users as $user) {
            // Fail closed on missing blacklist fields, withdrawn requests and disabled profiles.
            if (!is_array($user) || !in_array($user['id'] ?? null, $ids, true)
                || !empty($user['deactivated']) || !in_array($user['blacklisted'] ?? null, [0, false], true)
                || !in_array($user['blacklisted_by_me'] ?? null, [0, false], true)
                || ($user['friend_status'] ?? null) !== 2) continue;

            // Revalidate the local record and credential immediately before the write.
            $current = self::eligible()->ownedBy($ownerId)->find($accountId);
            if (!$current || $current->vkid !== $account->vkid || !self::enabled() || Cache::has(self::PAUSE_KEY)) return 'changed';
            if (!$this->sameCredential($account, $entry, $current, $version)) return 'changed';
            $this->withPhoneTracking($account, $entry, fn () => $this->api->acceptFriend($token, $user['id'], $version));
            // Revisit this page after removal, to avoid skipping a shifted item.
            Cache::put($key.':offset', $offset, now()->addDay());
            return 'accepted';
        }
        Cache::put($key.':offset', $next, now()->addDay());
        return 'skipped';
    }

    private function sameCredential(VkAccount $previous, ?VkAccountToken $entry, VkAccount $current, ?string $version): bool
    {
        $fresh = $this->entry($current);
        if ($entry) {
            return $fresh && $fresh->id === $entry->id
                && $fresh->getRawOriginal('access_token') === $entry->getRawOriginal('access_token')
                && $fresh->application?->api_version === $version;
        }
        return !$fresh && !$current->primaryOauthToken() && $current->check_token
            && $current->token_status === 'valid' && $current->getRawOriginal('token') === $previous->getRawOriginal('token');
    }

    private function withPhoneTracking(VkAccount $account, ?VkAccountToken $entry, callable $operation): mixed
    {
        try {
            return $operation();
        } catch (VkApiException $error) {
            if ($error->phoneStatus() !== null) {
                // Only account-level operations, after the token's identity was verified.
                // Never infer phone status from the applicant's profile or generic errors.
                DB::transaction(function () use ($account, $entry): void {
                    $current = self::eligible()->ownedBy($account->user_id)->lockForUpdate()->find($account->id);
                    if (!$current || $current->vkid !== $account->vkid || $current->mobile !== $account->mobile
                        || !$this->sameCredential($account, $entry, $current, $entry?->application?->api_version)) return;
                    if ($current->mobile) $current->forceFill(['mobile'=>false])->save();
                }, 3);
            }
            throw $error;
        }
    }
}
