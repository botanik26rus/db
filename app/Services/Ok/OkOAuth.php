<?php

namespace App\Services\Ok;

use App\Models\{OkAccount, OkAccountToken, OkApplication, User};
use Illuminate\Support\Facades\{Cache, DB, Http, RateLimiter};

/**
 * Compatibility with existing classic OK OAuth applications. VK ID tokens are never
 * accepted as OK tokens without a successful signed OK REST identity check.
 */
final class OkOAuth
{
    private const AUTHORIZE = 'https://connect.ok.ru/oauth/authorize';
    private const TOKEN = 'https://api.ok.ru/oauth/token.do';

    public function __construct(private readonly OkApi $api) {}

    public static function callback(): string
    {
        return rtrim((string)config('app.url'),'/').'/oauth/ok/callback';
    }

    public static function random(): string
    {
        return bin2hex(random_bytes(32));
    }

    public static function assertCallback(): void
    {
        $parts=parse_url((string)config('app.url'));
        if (!$parts || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) ||
            isset($parts['query']) || isset($parts['fragment']) ||
            (($parts['scheme']??null)!=='https' && !(app()->environment('local','testing') && ($parts['scheme']??null)==='http'))) {
            throw new OkTokenException('https');
        }
    }

    public static function scope(OkApplication $app): string
    {
        $permissions=preg_split('/[\s,;]+/',trim((string)$app->scope),-1,PREG_SPLIT_NO_EMPTY) ?: ['VALUABLE_ACCESS'];
        if (array_diff($permissions,OkApplication::PERMISSIONS)) throw new OkTokenException('scope');
        return implode(';',array_unique($permissions));
    }

    public static function identity(OkAccount $account): string
    {
        if (!preg_match('/^[0-9]{1,30}$/D',(string)$account->okid)) throw new OkTokenException('identity_missing');
        return (string)$account->okid;
    }

    public static function fingerprint(OkApplication $app): string
    {
        // Hash ciphertext, not decrypted credentials. Used to detect concurrent changes.
        return hash('sha256',serialize([$app->client_id,$app->application_key,$app->getRawOriginal('client_secret'),$app->scope]));
    }

    private static function assertKeys(OkApplication $app): void
    {
        if (!ctype_digit((string)$app->client_id) || !filled($app->application_key) || !filled($app->client_secret))
            throw new OkTokenException('app_keys');
    }

    public function authorizeUrl(OkApplication $app,string $state): string
    {
        self::assertCallback();
        self::assertKeys($app);
        return self::AUTHORIZE.'?'.http_build_query([
            'client_id'=>$app->client_id,'redirect_uri'=>self::callback(),
            'response_type'=>'code','state'=>$state,'scope'=>self::scope($app),
        ],'','&',PHP_QUERY_RFC3986);
    }

    private function exchange(OkApplication $app, #[\SensitiveParameter] array $grant): array
    {
        self::assertKeys($app);
        try {
            $response=Http::asForm()->acceptJson()->connectTimeout(5)->timeout(12)->withoutRedirecting()
                ->post(self::TOKEN,$grant+['client_id'=>$app->client_id,'client_secret'=>$app->client_secret]);
            $body=$response->json();
        } catch (\Throwable) {
            throw new OkTokenException('network');
        }
        if (!is_array($body)) throw new OkTokenException('response');
        if (isset($body['error'])) {
            $error=$body['error'];
            throw new OkTokenException(is_string($error) && in_array($error,['invalid_grant','invalid_client','invalid_scope'],true) ? $error : 'oauth_error');
        }
        if (!$response->successful()) throw new OkTokenException('oauth_error');
        if (!is_string($body['access_token']??null) || trim($body['access_token'])==='' || strlen($body['access_token'])>4096)
            throw new OkTokenException('response');
        foreach (['refresh_token','session_secret_key'] as $field) {
            if (isset($body[$field]) && (!is_string($body[$field]) || strlen($body[$field])>4096)) throw new OkTokenException('response');
        }

        return $body;
    }

    private function candidate(#[\SensitiveParameter] array $body, #[\SensitiveParameter] ?string $priorRefresh=null): OkAccountToken
    {
        $seconds=$body['expires_in']??null;
        $expires=(is_int($seconds)||is_string($seconds)) && preg_match('/^[0-9]{1,9}$/D',(string)$seconds)
            && (int)$seconds>0 && (int)$seconds<=315360000 ? now()->addSeconds((int)$seconds) : null;
        return new OkAccountToken([
            'access_token'=>$body['access_token'],
            'refresh_token'=>filled($body['refresh_token']??null) ? $body['refresh_token'] : $priorRefresh,
            // Never reuse a previous session secret with a newly issued access token.
            'session_secret_key'=>filled($body['session_secret_key']??null) ? $body['session_secret_key'] : null,
            'expires_at'=>$expires,
        ]);
    }

    private function account(int $owner,int $id,bool $lock=false): OkAccount
    {
        $query=OkAccount::query()->ownedBy($owner);
        if ($lock) $query->lockForUpdate();
        return $query->find($id) ?? throw new OkTokenException('stale');
    }

    private function application(int $owner,int $id,bool $lock=false): OkApplication
    {
        $query=OkApplication::query()->ownedBy($owner);
        if ($lock) $query->lockForUpdate();
        return $query->find($id) ?? throw new OkTokenException('stale');
    }

    private function token(int $owner,int $id,bool $lock=false): OkAccountToken
    {
        $query=OkAccountToken::query()->ownedBy($owner);
        if ($lock) $query->lockForUpdate();
        return $query->find($id) ?? throw new OkTokenException('stale');
    }

    private function assertUnchanged(OkAccount $account,OkApplication $app,string $identity,string $fingerprint): void
    {
        if (self::identity($account)!==$identity || !hash_equals($fingerprint,self::fingerprint($app)))
            throw new OkTokenException('stale');
    }

    public function obtain(int $owner,int $accountId,int $appId,string $identity,string $fingerprint,#[\SensitiveParameter] string $code): OkAccountToken
    {
        self::assertCallback();
        $account=$this->account($owner,$accountId);
        $app=$this->application($owner,$appId);
        $this->assertUnchanged($account,$app,$identity,$fingerprint);
        $candidate=$this->candidate($this->exchange($app,[
            'grant_type'=>'authorization_code','redirect_uri'=>self::callback(),'code'=>$code
        ]));
        $this->api->assertIdentity($candidate,$app,$identity);

        return DB::transaction(function () use ($owner,$accountId,$appId,$identity,$fingerprint,$candidate) {
            User::query()->whereKey($owner)->lockForUpdate()->firstOrFail();
            $account=$this->account($owner,$accountId,true);
            $app=$this->application($owner,$appId,true);
            $this->assertUnchanged($account,$app,$identity,$fingerprint);
            // New authorization creates an independent row. No imported or manual token is overwritten.
            $candidate->forceFill(['user_id'=>$owner,'ok_account_id'=>$account->id,'ok_application_id'=>$app->id,
                'source'=>'oauth','status'=>'valid','checked_at'=>now(),'check_error'=>null])->save();
            return $candidate;
        });
    }

    private function context(int $owner,int $id): array
    {
        $token=$this->token($owner,$id);
        $account=$this->account($owner,(int)$token->ok_account_id);
        if (!$token->ok_application_id) throw new OkTokenException('missing');
        $app=$this->application($owner,(int)$token->ok_application_id);
        return [$token,$account,$app,self::identity($account),self::fingerprint($app)];
    }

    private function withTokenLock(int $owner,int $id,callable $work): mixed
    {
        $lock=Cache::lock('ok-token-operation:'.$owner.':'.$id,90);
        if (!$lock->get()) throw new OkTokenException('busy');
        try {
            return $work();
        } finally {
            $lock->release();
        }
    }

    private function persist(int $owner,OkAccountToken $original,OkAccount $account,OkApplication $app,string $identity,string $fingerprint,#[\SensitiveParameter] array $changes): void
    {
        DB::transaction(function () use ($owner,$original,$account,$app,$identity,$fingerprint,$changes) {
            $currentAccount=$this->account($owner,$account->id,true);
            $fresh=$this->token($owner,$original->id,true);
            $currentApp=$this->application($owner,$app->id,true);
            $this->assertUnchanged($currentAccount,$currentApp,$identity,$fingerprint);
            foreach (['ok_account_id','ok_application_id','source','access_token','refresh_token','session_secret_key','expires_at'] as $field) {
                if ($fresh->getRawOriginal($field)!==$original->getRawOriginal($field)) throw new OkTokenException('stale');
            }
            // If another user action selected a different primary while we waited, respect that selection.
            $primary=$fresh->is_primary ? true : null;
            $fresh->fill($changes)->save();
            // The model resets verification on secret changes; restore only after confirmed identity.
            $fresh->forceFill(['status'=>'valid','checked_at'=>now(),'check_error'=>null,'is_primary'=>$primary])->save();
        });
    }

    public function refresh(int $owner,int $id): void
    {
        $this->withTokenLock($owner,$id,function() use ($owner,$id) {
            [$token,$account,$app,$identity,$fingerprint]=$this->context($owner,$id);
            if (!filled($token->refresh_token)) throw new OkTokenException('no_refresh');
            $candidate=$this->candidate($this->exchange($app,[
                'grant_type'=>'refresh_token','refresh_token'=>$token->refresh_token,
            ]),$token->refresh_token);
            $this->api->assertIdentity($candidate,$app,$identity);
            $this->persist($owner,$token,$account,$app,$identity,$fingerprint,[
                'access_token'=>$candidate->access_token,'refresh_token'=>$candidate->refresh_token,
                'session_secret_key'=>$candidate->session_secret_key,'expires_at'=>$candidate->expires_at,
            ]);
        });
    }

    public function extend(int $owner,int $id): void
    {
        $this->withTokenLock($owner,$id,function() use ($owner,$id) {
            [$token,$account,$app,$identity,$fingerprint]=$this->context($owner,$id);
            $this->api->assertIdentity($token,$app,$identity);
            $this->api->assertLongPermission($token,$app);
            // Provider quota is per OK user, not per inventory row or application.
            $key='ok-touch:'.hash('sha256',$identity);
            $lock=Cache::lock($key.':lock',30);
            if (!$lock->get()) throw new OkTokenException('busy');
            try {
                if (RateLimiter::tooManyAttempts($key,10)) throw new OkTokenException('touch_limit');
                RateLimiter::hit($key,31*86400);
                $expires=now()->addDays(30);
                $this->api->touchSession($token,$app);
            } finally {
                $lock->release();
            }
            $this->persist($owner,$token,$account,$app,$identity,$fingerprint,['expires_at'=>$expires]);
        });
    }
}
