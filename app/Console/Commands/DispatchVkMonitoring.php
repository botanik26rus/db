<?php
namespace App\Console\Commands;
use App\Jobs\{MonitorVkToken,MonitorVkStats,MonitorVkApplicationToken};
use App\Models\{VkAccount,VkAccountToken};
use Illuminate\Console\Command;

final class DispatchVkMonitoring extends Command
{
    protected $signature='vk:monitor-dispatch';
    protected $description='Queue due VK token checks and profile statistics';
    public function handle(): int
    {
        if (!config('vk_monitor.enabled')) return self::SUCCESS;
        $max=max(0,min(120,(int)config('vk_monitor.token_checks_per_minute')));
        $cutoff=now()->subMinutes(max(1,(int)config('vk_monitor.token_interval_minutes')));
        if ($max>0) {
            $legacy=VkAccount::query()->whereNotNull('token')->where('token','!=','')->whereDoesntHave('oauthTokens',fn($q)=>$q->where('is_primary',true))->where(fn($q)=>$q->whereNull('token_checked_at')->orWhere('token_checked_at','<=',$cutoff))->orderByRaw('CASE WHEN token_checked_at IS NULL THEN 0 ELSE 1 END')->orderBy('token_checked_at')->orderBy('id');
            $oauth=VkAccountToken::query()->whereNotNull('access_token')->whereHas('account')->whereHas('application')->where(function($q)use($cutoff){
                $q->whereNull('checked_at')->orWhere('checked_at','<=',$cutoff)->orWhere(function($q){$q->where('is_primary',true)->whereHas('account',fn($a)=>$a->whereNull('token_checked_at'));})->orWhere(function($q){
                    $q->where('auth_mode','vkid')->where('auto_refresh',true)->whereNotNull('refresh_token')->whereNotNull('device_id')->where('expires_at','<=',now()->addMinutes(max(1,(int)config('vk_monitor.refresh_before_minutes',10))))
                        ->where(fn($q)=>$q->whereNull('refresh_attempted_at')->orWhere('refresh_attempted_at','<=',now()->subMinutes(5)))
                        ->where(fn($q)=>$q->whereNull('refresh_error')->orWhereNotIn('refresh_error',['oauth_invalid_grant','oauth_invalid_token','oauth_identity']));
                });
            })->orderByRaw('CASE WHEN checked_at IS NULL THEN 0 ELSE 1 END')->orderBy('checked_at')->orderBy('id');
            // Fair share of the existing global budget; unused slots go to the other queue.
            $share=(int)floor($max/2)+(now()->minute%2===0?$max%2:0);
            $a=(clone $oauth)->limit($share)->get(['id','user_id','vk_account_id']);
            $b=$legacy->limit($max-$a->count())->get(['id','user_id']);
            if ($max>$a->count()+$b->count()) $a=$a->concat($oauth->whereNotIn('id',$a->pluck('id'))->limit($max-$a->count()-$b->count())->get(['id','user_id','vk_account_id']));
            foreach($a as $entry) MonitorVkApplicationToken::dispatch((int)$entry->user_id,(int)$entry->vk_account_id,(int)$entry->id);
            foreach($b as $account) MonitorVkToken::dispatch((int)$account->user_id,(int)$account->id);
        }
        $limit=max(0,min(120,(int)config('vk_monitor.stats_checks_per_minute')));
        if ($limit>0) {
            $cutoff=now()->subMinutes(max(1,(int)config('vk_monitor.stats_interval_minutes')));
            VkAccount::query()->where('stats_auto_enabled',true)->where(fn($q)=>$q->where(fn($q)=>$q->whereNotNull('token')->where('token','!=',''))->orWhereHas('oauthTokens',fn($q)=>$q->where('is_primary',true)->whereNotNull('access_token')))->where('token_status','valid')->where('check_token',true)
                ->where(fn($q)=>$q->whereNull('stats_attempted_at')->orWhere('stats_attempted_at','<=',$cutoff))->orderByRaw('CASE WHEN stats_attempted_at IS NULL THEN 0 ELSE 1 END')->orderBy('stats_attempted_at')->orderBy('id')->limit($limit)->get(['id','user_id'])->each(fn($account)=>MonitorVkStats::dispatch((int)$account->user_id,(int)$account->id));
        }
        return self::SUCCESS;
    }
}
