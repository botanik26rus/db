<?php
namespace App\Jobs;

use App\Models\VkAccount;
use App\Services\Vk\VkMonitor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

final class MonitorVkStats implements ShouldQueue, ShouldBeUnique
{
    use Queueable;
    public int $tries = 0;
    public int $maxExceptions = 3;
    public int $backoff = 30;
    public int $timeout = 45;
    public int $uniqueFor = 7200;
    public function retryUntil(): \DateTimeInterface { return now()->addHours(2); }
    public function __construct(public int $ownerId, public int $accountId) { $this->onQueue('vk-stats'); }
    public function uniqueId(): string { return $this->ownerId.':'.$this->accountId; }
    public function middleware(): array { return [(new WithoutOverlapping('vk-account:'.$this->uniqueId()))->shared()->releaseAfter(15)->expireAfter(60), new \Illuminate\Queue\Middleware\RateLimited('vk-stats')]; }
    public function handle(VkMonitor $monitor): void
    {
        $account = VkAccount::query()->ownedBy($this->ownerId)->find($this->accountId);
        if ($account && $account->stats_auto_enabled && config('vk_monitor.enabled') && config('vk_monitor.stats_checks_per_minute') > 0) $monitor->stats($account);
    }
}
