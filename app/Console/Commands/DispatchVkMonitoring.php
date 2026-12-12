<?php
namespace App\Console\Commands;

use App\Jobs\{MonitorVkToken, MonitorVkStats};
use App\Models\VkAccount;
use Illuminate\Console\Command;

final class DispatchVkMonitoring extends Command
{
    protected $signature = 'vk:monitor-dispatch';
    protected $description = 'Queue due VK token checks and profile statistics';
    public function handle(): int
    {
        if (! config('vk_monitor.enabled')) return self::SUCCESS;
        foreach ([['token_checked_at','token_interval_minutes','token_checks_per_minute',MonitorVkToken::class], ['stats_attempted_at','stats_interval_minutes','stats_checks_per_minute',MonitorVkStats::class]] as [$field,$interval,$limit,$job]) {
            $max = max(0, min(120, (int)config('vk_monitor.'.$limit)));
            if ($max === 0) continue;
            $cutoff = now()->subMinutes(max(1,(int)config('vk_monitor.'.$interval)));
            $query = VkAccount::query()->whereNotNull('token')->where('token','!=','')
                ->where(fn ($query) => $query->whereNull($field)->orWhere($field,'<=',$cutoff));
            if ($job === MonitorVkStats::class) $query->where('token_status','valid')->where('check_token',true);
            $query->orderByRaw('CASE WHEN '.$field.' IS NULL THEN 0 ELSE 1 END')->orderBy($field)->orderBy('id')->limit($max)->get(['id','user_id'])->each(fn ($account) => $job::dispatch((int)$account->user_id,(int)$account->id));
        }
        return self::SUCCESS;
    }
}
