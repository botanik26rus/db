<?php

namespace App\Console\Commands;

use App\Jobs\AcceptVkFriendRequest;
use App\Services\Vk\VkFriendRequests;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

final class DispatchVkFriendRequests extends Command
{
    protected $signature = 'vk:friends-dispatch';
    protected $description = 'Queue one due incoming friend request check for an explicitly enabled owner';

    public function handle(): int
    {
        if (!VkFriendRequests::enabled() || Cache::has(VkFriendRequests::PAUSE_KEY) || Cache::has('vk-friend-requests:global-cooldown')) return self::SUCCESS;
        $cursor = max(0, (int)Cache::get(VkFriendRequests::CURSOR_KEY, 0));
        $query = VkFriendRequests::eligible()->select(['id','user_id']);
        // Round-robin, including a wrap to the beginning. No unbounded collection in memory.
        foreach ([(clone $query)->where('id', '>', $cursor), (clone $query)->where('id', '<=', $cursor)] as $range) {
            foreach ($range->lazyById(100) as $account) {
                if (Cache::has(VkFriendRequests::key($account->user_id, $account->id).':cooldown')) continue;
                AcceptVkFriendRequest::dispatch((int)$account->user_id, (int)$account->id);
                Cache::put(VkFriendRequests::CURSOR_KEY, (int)$account->id, now()->addDays(7));
                return self::SUCCESS;
            }
        }
        return self::SUCCESS;
    }
}
