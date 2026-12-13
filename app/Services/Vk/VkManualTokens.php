<?php
namespace App\Services\Vk;

use App\Models\{VkAccount,VkAccountToken,VkApplication};
use Illuminate\Support\Facades\DB;

final class VkManualTokens
{
    public function __construct(private VkApi $api) {}

    public function add(VkAccount $account, int $applicationId, #[\SensitiveParameter] ?string $access, bool $legacy=false): VkAccountToken
    {
        $app=VkApplication::query()->ownedBy($account->user_id)->where('mode','classic')->findOrFail($applicationId);
        $access=$legacy ? $account->token : trim((string)$access);
        if (!$access || strlen($access)>16384) throw new VkApiException('oauth_missing_token');
        if (!$legacy && !$this->api->matches($account->vkid,$this->api->profile($access,false,$app->api_version))) throw new VkApiException('account_mismatch');
        return DB::transaction(function() use ($account,$app,$access,$legacy) {
            $current=VkAccount::query()->ownedBy($account->user_id)->lockForUpdate()->findOrFail($account->id);
            $application=VkApplication::query()->ownedBy($account->user_id)->where('mode','classic')->lockForUpdate()->findOrFail($app->id);
            if ($current->vkid!==$account->vkid || $application->client_id!==$app->client_id || ($legacy && $current->token!==$access)) throw new VkApiException('oauth_app_changed');
            $source=$legacy?'legacy':'manual';
            $entry=$current->oauthTokens()->ownedBy($current->user_id)->where('vk_application_id',$application->id)->where('source',$source)->first();
            // Never replace a different manually saved/legacy credential silently.
            if ($entry && filled($entry->access_token) && $entry->access_token!==$access) throw new VkApiException('token_slot_occupied');
            $entry ??= new VkAccountToken;
            $primary=$entry->is_primary || !$current->primaryOauthToken();
            $entry->forceFill(['user_id'=>$current->user_id,'vk_account_id'=>$current->id,'vk_application_id'=>$application->id,'source'=>$source,'auth_mode'=>'classic','access_token'=>$access,'auto_refresh'=>false,'is_primary'=>$primary?true:null,'status'=>null,'checked_at'=>null,'check_error'=>null,'permissions_mask'=>null,'permissions_checked_at'=>null,'permissions_error'=>null])->save();
            if ($legacy) $current->token='';
            if ($primary) $current->forceFill(['token_status'=>null,'token_checked_at'=>null,'token_error'=>null,'check_token'=>false,'stats_attempted_at'=>null]);
            $current->save();
            return $entry;
        },3);
    }
}
