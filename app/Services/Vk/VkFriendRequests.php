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
        return VkAccount::query()->whereIn('user_id', self::owners())->where('friend_token_policy','!=','off')->where(function (Builder $q) {
            $q->where(function (Builder $legacy) {
                $legacy->where('friend_token_policy','auto')->where('token_status', 'valid')->where('check_token', true)
                    ->whereNotNull('token')->where('token', '!=', '')
                    ->whereDoesntHave('oauthTokens', fn ($t) => $t->where('is_primary', true));
            })->orWhereHas('oauthTokens', function (Builder $t) {
                $t->whereColumn('vk_account_tokens.user_id', 'vk_accounts.user_id');
                self::validEntries($t)->where(fn($q)=>$q->whereHas('account',fn($a)=>$a->where('friend_token_policy','auto'))->orWhere('for_friends',true));
            });
        });
    }

    private static function validEntries(Builder $query): Builder
    {
        return $query->where('status', 'valid')->whereNotNull('access_token')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->where(fn($q)=>$q->where('auth_mode','classic')->orWhere(fn($q)=>$q->where('auth_mode','vkid')->whereRaw('(permissions_mask & 2) = 2')))
            ->where(fn($q)=>$q->whereNull('permissions_mask')->orWhereRaw('(permissions_mask & 2) = 2'))
            ->whereHas('application', fn ($q) => $q->whereColumn('vk_applications.user_id', 'vk_account_tokens.user_id'));
    }

    public static function key(int $ownerId, int $accountId): string
    {
        return 'vk-friend-requests:'.$ownerId.':'.$accountId;
    }

    public static function status(VkAccount $account): string
    {
        if ($account->trashed() || $account->friend_token_policy === 'off' || !self::enabled() || !in_array((int)$account->user_id, self::owners(), true)) return 'off';
        $result = Cache::get(self::key($account->user_id, $account->id).':result', []);
        $status = is_string($result['status'] ?? null) ? $result['status'] : 'waiting';
        // Keep the affected account's error visible even if a global pause is active.
        if (!in_array($status, ['waiting','accepted','no_requests','skipped','disabled','changed'], true)) return $status;
        if (Cache::has(self::PAUSE_KEY)) return 'paused';
        if ($account->friend_token_policy==='selected' && !self::eligible()->whereKey($account->id)->exists()) return 'no_token';
        return $status;
    }

    public static function statusLabel(VkAccount $account): string
    {
        $status = self::status($account);
        if ($status === 'paused') {
            $reason = Cache::get(self::PAUSE_KEY);
            return 'Общая пауза автоприёма: '.self::reasonLabel(is_string($reason) ? $reason : 'unknown').' (на одном из аккаунтов)';
        }
        $label = self::reasonLabel($status);
        $used = Cache::get(self::key($account->user_id,$account->id).':used_token');
        if (is_int($used)) {
            $entry=$account->oauthTokens()->ownedBy($account->user_id)->whereHas('application',fn($q)=>$q->ownedBy($account->user_id))->with('application')->find($used);
            if ($entry) $label .= ' · Последний токен: '.$entry->application->name.' #'.$entry->id;
        } elseif ($used === 'legacy') $label .= ' · Последний токен: старый';
        return $label;
    }

    public static function statusIcon(string $status): string
    {
        return match ($status) {
            'accepted' => 'heroicon-o-check-circle',
            'no_requests' => 'heroicon-o-inbox',
            'skipped' => 'heroicon-o-minus-circle',
            'waiting' => 'heroicon-o-clock',
            'off' => 'heroicon-o-power',
            'paused', 'disabled' => 'heroicon-o-pause-circle',
            'phone_missing', 'phone_validation_required' => 'heroicon-o-device-phone-mobile',
            'no_token' => 'heroicon-o-key',
            'changed' => 'heroicon-o-arrow-path',
            default => 'heroicon-o-exclamation-circle',
        };
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            'accepted' => 'success',
            'waiting','changed' => 'info',
            'off','no_requests','skipped' => 'gray',
            'paused','disabled','no_token','phone_missing','phone_validation_required' => 'warning',
            default => 'danger',
        };
    }

    public static function reasonLabel(string $status): string
    {
        $label = match ($status) {
            'off' => 'Автоприём выключен',
            'waiting' => 'Ожидает проверки',
            'accepted' => 'Заявка принята',
            'no_requests' => 'Нет заявок на проверенной странице',
            'skipped' => 'Нет подходящих заявок на проверенной странице',
            'no_token' => 'Нет подходящего токена с доступом к друзьям',
            'account_mismatch' => 'Не удалось подтвердить принадлежность токена аккаунту',
            'changed' => 'Данные изменились во время проверки',
            'disabled' => 'Автоприём приостановлен',
            'phone_missing', 'vk_146' => 'Номер телефона не указан (VK 146)',
            'phone_validation_required', 'vk_3301' => 'Требуется подтверждение телефона (VK 3301)',
            'network' => 'Не удалось связаться с ВКонтакте',
            'unexpected_response', 'unexpected_requests', 'unexpected_profile' => 'ВКонтакте вернул неожиданный ответ',
            'friend_not_approved' => 'ВКонтакте не подтвердил принятие заявки. Автоприём приостановлен',
            'vk_5' => 'Токен недействителен или авторизация отозвана (VK 5)',
            'vk_6' => 'Слишком много запросов к ВКонтакте (VK 6)',
            'vk_7' => 'Недостаточно прав для действия (VK 7)',
            'vk_9' => 'Ограничение частоты действий ВКонтакте (VK 9)',
            'vk_14' => 'Требуется пройти CAPTCHA в ВКонтакте (VK 14)',
            'vk_15' => 'Доступ запрещён (VK 15)',
            'vk_17' => 'Требуется дополнительная проверка аккаунта (VK 17)',
            'vk_18' => 'Профиль удалён или заблокирован (VK 18)',
            'vk_29' => 'Превышен лимит запросов ВКонтакте (VK 29)',
            'http_429' => 'Превышен лимит HTTP-запросов (HTTP 429)',
            'internal_error' => 'Внутренняя ошибка обработки заявки',
            default => null,
        };
        if ($label !== null) return $label;
        if (preg_match('/^vk_([0-9]{1,10})$/D', $status, $m)) return 'ВКонтакте отклонил запрос (VK '.$m[1].')';
        if (preg_match('/^http_([0-9]{3})$/D', $status, $m)) return 'Ошибка связи с ВКонтакте (HTTP '.$m[1].')';
        return 'Неизвестная ошибка автоприёма';
    }

    public static function interval(): int
    {
        return max(5, min(1440, (int)config('vk_monitor.friend_requests_interval_minutes', 15)));
    }

    private function entry(VkAccount $account): ?VkAccountToken
    {
        // Prefer the primary eligible token in auto mode; selected mode never falls back.
        // Unknown grant is allowed to be checked by the API; explicit absence of friends is not.
        return self::validEntries($account->oauthTokens()->getQuery()->ownedBy($account->user_id))
            ->when($account->friend_token_policy==='selected',fn($q)=>$q->where('for_friends',true))
            ->with('application')->orderByDesc('is_primary')->orderBy('id')->get()->first(function (VkAccountToken $entry) {
                if (!filled($entry->access_token)) return false;
                if ($entry->permissions_mask !== null) return ($entry->permissions_mask & 2) === 2;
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
        $legacy = $account->friend_token_policy==='auto' && !$account->primaryOauthToken() && $account->check_token && $account->token_status === 'valid';
        $token = $entry ? $entry->access_token : ($legacy ? $account->token : null);
        if (!filled($token)) return 'no_token';
        $version = $entry?->application?->api_version;
        $key = self::key($ownerId, $accountId);
        Cache::put($key.':used_token', $entry ? (int)$entry->id : 'legacy', now()->addDays(7));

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
        return $current->friend_token_policy==='auto' && !$fresh && !$current->primaryOauthToken() && $current->check_token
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
