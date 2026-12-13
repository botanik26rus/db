<?php
namespace App\Jobs;

use App\Models\VkAccountToken;
use App\Services\Vk\{VkOAuth,VkMonitor,VkTokenPermissions};
use Illuminate\Contracts\Queue\{ShouldQueue,ShouldBeUnique};
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\{WithoutOverlapping,RateLimited};

final class MonitorVkApplicationToken implements ShouldQueue, ShouldBeUnique
{
    use Queueable;
    public int $tries=0;
    public int $maxExceptions=3;
    public int $timeout=45;
    public int $uniqueFor=7200;
    public function __construct(public int $ownerId,public int $accountId,public int $tokenId) { $this->onQueue('vk-tokens'); }
    public function uniqueId(): string { return $this->ownerId.':'.$this->tokenId; }
    public function retryUntil(): \DateTimeInterface { return now()->addHours(2); }
    public function middleware(): array { return [(new WithoutOverlapping('vk-account:'.$this->ownerId.':'.$this->accountId))->shared()->releaseAfter(15)->expireAfter(60),new RateLimited('vk-tokens')]; }
    public function handle(VkOAuth $oauth,VkMonitor $monitor): void
    {
        if (!config('vk_monitor.enabled') || config('vk_monitor.token_checks_per_minute')<=0) return;
        $entry=VkAccountToken::query()->ownedBy($this->ownerId)->where('vk_account_id',$this->accountId)->whereHas('account',fn($q)=>$q->ownedBy($this->ownerId))->whereHas('application',fn($q)=>$q->ownedBy($this->ownerId))->find($this->tokenId);
        if (!$entry) return;
        $oauth->refresh($entry);
        $entry=$entry->fresh();
        if ($entry) {
            $monitor->checkEntry($entry);
            $entry=$entry->fresh();
            if ($entry && $entry->status==='valid' && (!$entry->permissions_checked_at || $entry->permissions_checked_at->lt(now()->subDay()))) app(VkTokenPermissions::class)->check($entry);
        }
    }
}
