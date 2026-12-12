<?php
namespace App\Services\Vk;

use App\Models\VkAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

final class VkMonitor
{
    public function __construct(private VkApi $api) {}

    public function check(VkAccount $account): void
    {
        $fields = ['token_checked_at'=>now(), 'token_error'=>null];
        if (trim((string)$account->token) === '') {
            $fields += ['token_status'=>'missing','check_token'=>false];
        } else {
            try {
                $profile = $this->api->profile($account->token, false);
                $valid = $this->api->matches($account->vkid, $profile);
                $fields += ['token_status'=>$valid ? 'valid' : 'mismatch','check_token'=>$valid];
            } catch (VkApiException $e) {
                // Only an explicit user authorization failure invalidates the token.
                $fields['token_error'] = $e->reason;
                $fields['token_status'] = $e->apiCode === 5 ? 'invalid' : 'error';
                $fields['check_token'] = false;
            }
        }
        $this->saveCurrent($account, $fields);
    }

    public function stats(VkAccount $account): void
    {
        if ($account->token_status !== 'valid' || ! $account->check_token || ! $account->token) return;
        $fields = ['stats_attempted_at'=>now(), 'stats_error'=>null];
        try {
            $profile = $this->api->profile($account->token);
            if (! $this->api->matches($account->vkid, $profile)) throw new VkApiException('account_mismatch');
            $fields['vk_online'] = isset($profile['online']) ? (bool)$profile['online'] : null;
            $fields['vk_last_seen_at'] = isset($profile['last_seen']['time']) && is_numeric($profile['last_seen']['time']) && $profile['last_seen']['time'] > 0 ? Carbon::createFromTimestamp((int)$profile['last_seen']['time']) : null;
            $fields['vk_screen_name'] = isset($profile['screen_name']) ? mb_substr((string)$profile['screen_name'],0,255) : null;
            $fields['vk_profile_status'] = match ($profile['deactivated'] ?? null) { 'deleted'=>'deleted','banned'=>'banned',default=>'active' };
            $photo = $profile['photo_200'] ?? null;
            // Store URL only; do not make a server-side request to arbitrary URLs.
            if (is_string($photo) && strlen($photo) <= 2048 && filter_var($photo,FILTER_VALIDATE_URL) && parse_url($photo,PHP_URL_SCHEME)==='https') $fields['vk_photo_url']=$photo;
            $errors = [];
            foreach (['friendsget'=>['friends.get','friends'], 'followers'=>['users.getFollowers','followers']] as $column=>[$method,$counter]) {
                $count = $column === 'followers' ? ($profile['followers_count'] ?? $profile['counters'][$counter] ?? null) : ($profile['counters'][$counter] ?? null);
                if (! is_int($count) || $count < 0) {
                    try { $count = $this->api->call($method,$account->token,['user_id'=>$profile['id'],'count'=>1])['count'] ?? null; }
                    catch (VkApiException $e) {
                        if ($e->apiCode === 5) throw $e;
                        $errors[]=$column.':'.$e->reason; continue;
                    }
                }
                if (is_int($count) && $count >= 0 && $count <= 2147483647) $fields[$column]=$count;
                else $errors[]=$column.':missing';
            }
            $fields['stats_checked_at']=now();
            if ($errors) $fields['stats_error']=substr(implode(';',$errors),0,80);
        } catch (VkApiException $e) {
            $fields['stats_error']=$e->reason;
            if ($e->apiCode === 5 || $e->reason === 'account_mismatch') {
                $fields += ['token_status'=>$e->apiCode === 5 ? 'invalid' : 'mismatch','check_token'=>false,'token_error'=>$e->reason,'token_checked_at'=>now()];
            }
        }
        $this->saveCurrent($account,$fields, true);
    }

    private function saveCurrent(VkAccount $previous, array $fields, bool $stats = false): void
    {
        DB::transaction(function () use ($previous,$fields,$stats): void {
            $current = VkAccount::query()->ownedBy($previous->user_id)->lockForUpdate()->find($previous->id);
            if (! $current || $current->getRawOriginal('token') !== $previous->getRawOriginal('token') || $current->vkid !== $previous->vkid || ($stats && $current->token_status !== 'valid')) return;
            $current->forceFill($fields)->save();
        }, 3);
    }
}
