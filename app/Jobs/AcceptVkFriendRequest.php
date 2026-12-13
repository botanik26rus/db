<?php

namespace App\Jobs;

use App\Services\Vk\{VkFriendRequests, VkApiException};
use Illuminate\Contracts\Queue\{ShouldQueue, ShouldBeUnique};
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;

final class AcceptVkFriendRequest implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 45;
    public int $uniqueFor = 180;

    public function __construct(public int $ownerId, public int $accountId)
    {
        $this->onQueue('vk-stats');
    }

    // Only one pending job for this feature across all owners/accounts.
    public function uniqueId(): string { return 'vk-friend-requests'; }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('vk-account:'.$this->ownerId.':'.$this->accountId))->shared()->dontRelease()->expireAfter(60)];
    }

    public function failed(?\Throwable $exception): void
    {
        if (!VkFriendRequests::enabled() || !in_array($this->ownerId, VkFriendRequests::owners(), true)) return;
        $key = VkFriendRequests::key($this->ownerId, $this->accountId);
        Cache::put($key.':result', ['status'=>'internal_error','at'=>now()->toIso8601String()], now()->addDays(7));
    }

    public function handle(VkFriendRequests $service): void
    {
        if (!VkFriendRequests::enabled() || !in_array($this->ownerId, VkFriendRequests::owners(), true) || Cache::has(VkFriendRequests::PAUSE_KEY)) return;
        $key = VkFriendRequests::key($this->ownerId, $this->accountId);
        if (Cache::has($key.':cooldown')) return;
        // Fixed global pacing and per-account interval; never sleep inside a worker.
        if (!Cache::add('vk-friend-requests:global-cooldown', 1, 60)) return;
        if (!Cache::add($key.':cooldown', 1, now()->addMinutes(VkFriendRequests::interval()))) return;
        try {
            $status = $service->run($this->ownerId, $this->accountId);
        } catch (VkApiException $e) {
            $status = $e->phoneStatus() ?? $e->reason;
            if (in_array($e->apiCode, [6,9,14,17,24,25,29,32,146,3300,3301,3302,3303,3304,11500], true) || in_array($e->reason, ['http_429','friend_not_approved'], true)) {
                // Stop all acceptance attempts, including across accounts; do not rotate tokens.
                Cache::put(VkFriendRequests::PAUSE_KEY, $status, now()->addDay());
                if ($e->phoneStatus() !== null) Cache::put($key.':cooldown', 1, now()->addDay());
            } elseif (in_array($e->apiCode, [5,7,15,18,20,21,23,37,242], true)) {
                Cache::put($key.':cooldown', 1, now()->addDay());
            } else {
                Cache::put($key.':cooldown', 1, now()->addHour());
            }
        }
        // Ensure a full interval after the last operation as well.
        Cache::put('vk-friend-requests:global-cooldown', 1, 60);
        Cache::put($key.':result', ['status'=>$status, 'at'=>now()->toIso8601String()], now()->addDays(7));
    }
}
