<?php
namespace App\Services\Vk;

use App\Models\{VkAccount,VkAccountToken,VkApplication};
use Illuminate\Support\Facades\{DB,Http};

final class VkOAuth
{
    public const CLASSIC_BLANK = 'https://oauth.vk.com/blank.html';
    public static function redirectUri(VkApplication $app): string { return $app->usesBlankRedirect() ? self::CLASSIC_BLANK : self::callback(); }
    public static function callback(): string { return rtrim((string)config('app.url'),'/').'/oauth/vk/callback'; }
    public static function random(): string { return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='); }
    public static function challenge(string $verifier): string { return rtrim(strtr(base64_encode(hash('sha256',$verifier,true)), '+/', '-_'), '='); }
    public function authorizeUrl(VkApplication $app,string $state,string $verifier): string
    {
        $params = ['client_id'=>$app->client_id,'redirect_uri'=>self::redirectUri($app),'state'=>$state,'scope'=>$app->requestedScope()];
        if ($app->mode === 'vkid') {
            $url = 'https://id.vk.ru/authorize';
            $params += ['response_type'=>'code','code_challenge'=>self::challenge($verifier),'code_challenge_method'=>'s256'];
        } else {
            $url = 'https://oauth.vk.com/authorize';
            $params += ['response_type'=>'token','display'=>'popup','v'=>$app->api_version];
        }
        return $url.'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);
    }
    private function post(string $path, #[\SensitiveParameter] array $params): array
    {
        try {
            $response=Http::asForm()->acceptJson()->connectTimeout(4)->timeout(10)->withOptions(['allow_redirects'=>false])->post('https://id.vk.ru/oauth2/'.$path,$params);
            $body=$response->json();
        } catch (\Throwable) { throw new VkApiException('oauth_network'); }
        if (!is_array($body)) throw new VkApiException('oauth_response');
        if (isset($body['error'])) throw new VkApiException(in_array($body['error'],['invalid_grant','invalid_token','invalid_client','invalid_scope','access_denied'],true) ? 'oauth_'.$body['error'] : 'oauth_error');
        if (!$response->successful()) throw new VkApiException('oauth_http_'.$response->status());
        return $body;
    }
    private function requireToken(#[\SensitiveParameter] array $body): void
    {
        if (!is_string($body['access_token'] ?? null) || $body['access_token']==='' || strlen($body['access_token'])>16384) throw new VkApiException('oauth_missing_token');
    }
    public function exchange(VkApplication $app, #[\SensitiveParameter] string $code,string $device,string $state,#[\SensitiveParameter] string $verifier): array
    {
        $body=$this->post('auth',['grant_type'=>'authorization_code','client_id'=>$app->client_id,'redirect_uri'=>self::callback(),'code'=>$code,'device_id'=>$device,'state'=>$state,'code_verifier'=>$verifier]);
        $this->requireToken($body);
        if (!is_string($body['state']??null) || !hash_equals($state,$body['state'])) throw new VkApiException('oauth_state');
        $profile=$this->userInfo($app,$body['access_token']);
        if (isset($body['user_id']) && (string)$body['user_id']!==(string)$profile['id']) throw new VkApiException('oauth_identity');
        return [$body,$profile,$device];
    }
    public function userInfo(VkApplication $app, #[\SensitiveParameter] string $token): array
    {
        $body=$this->post('user_info',['client_id'=>$app->client_id,'access_token'=>$token]);
        $profile=$body['user']??null;
        if (!is_array($profile) || !ctype_digit((string)($profile['user_id']??''))) throw new VkApiException('oauth_identity');
        return ['id'=>(string)$profile['user_id'],'first_name'=>$profile['first_name']??null,'last_name'=>$profile['last_name']??null,'email'=>$profile['email']??null,'photo_200'=>$profile['avatar']??null];
    }
    public function legacy(VkApplication $app, #[\SensitiveParameter] array $body): array
    {
        $this->requireToken($body);
        $profile=app(VkApi::class)->profile($body['access_token'],false,$app->api_version);
        if (!ctype_digit((string)($body['user_id']??'')) || (string)$profile['id']!==(string)$body['user_id']) throw new VkApiException('oauth_identity');
        return [$body,$profile,null];
    }
    private function expiry(array $body): ?\Illuminate\Support\Carbon
    {
        $seconds=filter_var($body['expires_in']??null,FILTER_VALIDATE_INT);
        return $seconds>0 && $seconds<=315360000 ? now()->addSeconds($seconds) : null;
    }
    public function store(int $owner,VkApplication $app,?int $target,bool $primary,#[\SensitiveParameter] array $body,array $profile,?string $device,?string $requestedScope=null): VkAccount
    {
        $this->requireToken($body);
        return DB::transaction(function () use ($owner,$app,$target,$primary,$body,$profile,$device,$requestedScope) {
            // Serialize account discovery/creation and token switches per owner.
            \App\Models\User::query()->whereKey($owner)->lockForUpdate()->firstOrFail();
            $current=VkApplication::query()->ownedBy($owner)->lockForUpdate()->findOrFail($app->id);
            if ($current->client_id!==$app->client_id || $current->mode!==$app->mode) throw new VkApiException('oauth_app_changed');
            $id=(string)$profile['id'];
            $query=VkAccount::query()->ownedBy($owner)->withTrashed()->lockForUpdate();
            $aliases=[$id,'id'.$id];
            if (is_string($profile['screen_name']??null) && $profile['screen_name']!=='') $aliases[]=$profile['screen_name'];
            $account=$target ? $query->findOrFail($target) : $query->whereIn('vkid',$aliases)->first();
            if ($account && ($account->trashed() || !app(VkApi::class)->matches($account->vkid,$profile))) throw new VkApiException('oauth_identity_or_deleted');
            if (!$account) {
                $account=new VkAccount;
                $account->forceFill(['user_id'=>$owner,'vkid'=>$id,'token'=>'','username'=>mb_substr(trim(($profile['first_name']??'').' '.($profile['last_name']??'')),0,100)])->save();
            }
            $entry=$account->oauthTokens()->ownedBy($owner)->where('vk_application_id',$app->id)->lockForUpdate()->first();
            if (!$entry) $entry=new VkAccountToken;
            $activate=$primary || $entry->is_primary || (!$account->primaryOauthToken() && !$account->token);
            if ($activate) $account->oauthTokens()->ownedBy($owner)->where('is_primary',true)->when($entry->exists,fn($q)=>$q->where('id','!=',$entry->id))->update(['is_primary'=>null]);
            $entry->forceFill(['user_id'=>$owner,'vk_account_id'=>$account->id,'vk_application_id'=>$app->id,'auth_mode'=>$app->mode,'requested_scope'=>$requestedScope ?? $app->requestedScope(),'access_token'=>$body['access_token'],'refresh_token'=>$app->mode==='vkid' ? ($body['refresh_token']??null) : null,'device_id'=>$device,'granted_scope'=>is_string($body['scope']??null)?mb_substr($body['scope'],0,8192):null,'obtained_at'=>now(),'expires_at'=>$this->expiry($body),'refresh_attempted_at'=>null,'refresh_error'=>null,'status'=>null,'checked_at'=>null,'check_error'=>null,'auto_refresh'=>$entry->exists ? $entry->auto_refresh : true,'is_primary'=>$activate?true:null])->save();
            if (!$account->email && filter_var($profile['email']??($app->mode==='classic'?($body['email']??null):null),FILTER_VALIDATE_EMAIL)) $account->email=$profile['email']??$body['email'];
            if (!$account->vk_photo_url && isset($profile['photo_200'])) $account->vk_photo_url=$profile['photo_200'];
            if ($activate) $account->forceFill(['token_status'=>null,'token_checked_at'=>null,'token_error'=>null,'stats_attempted_at'=>null,'check_token'=>false]);
            $account->save();
            return $account;
        },3);
    }
    public function refresh(VkAccountToken $entry): void
    {
        // A refresh token may be single-use. Serialize refresh and saving of rotated credentials.
        DB::transaction(function () use ($entry) {
            $account=VkAccount::query()->ownedBy($entry->user_id)->lockForUpdate()->find($entry->vk_account_id);
            if (!$account) return;
            $token=VkAccountToken::query()->ownedBy($entry->user_id)->lockForUpdate()->find($entry->id);
            if (!$token || !$token->auto_refresh || !$token->refresh_token || !$token->device_id || !$token->expires_at || $token->expires_at->gt(now()->addMinutes(max(1,(int)config('vk_monitor.refresh_before_minutes',10))))) return;
            if ($token->refresh_attempted_at?->gt(now()->subMinutes(5)) || in_array($token->refresh_error,['oauth_invalid_grant','oauth_invalid_token','oauth_identity'],true)) return;
            $app=VkApplication::query()->ownedBy($token->user_id)->find($token->vk_application_id);
            if (!$app || $token->auth_mode!=='vkid') return;
            $token->refresh_attempted_at=now();
            try {
                $state=self::random();
                $body=$this->post('auth',['grant_type'=>'refresh_token','client_id'=>$app->client_id,'redirect_uri'=>self::callback(),'refresh_token'=>$token->refresh_token,'device_id'=>$token->device_id,'state'=>$state]);
                $this->requireToken($body);
                if (!is_string($body['state']??null) || !hash_equals($state,$body['state']) || (isset($body['user_id']) && !app(VkApi::class)->matches($account->vkid,['id'=>$body['user_id']]))) throw new VkApiException('oauth_identity');
                $token->forceFill(['status'=>null,'checked_at'=>null,'check_error'=>null,'access_token'=>$body['access_token'],'refresh_token'=>$body['refresh_token']??$token->refresh_token,'expires_at'=>$this->expiry($body),'obtained_at'=>now(),'granted_scope'=>is_string($body['scope']??null)?$body['scope']:$token->granted_scope,'refresh_error'=>null]);
                if ($token->is_primary) $account->forceFill(['token_status'=>null,'token_checked_at'=>null,'check_token'=>false,'token_error'=>null])->save();
            } catch (VkApiException $e) { $token->refresh_error=$e->reason; }
            $token->save();
        },1); // Never replay a possibly already consumed refresh token after a DB deadlock.
    }
}
