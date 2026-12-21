<?php
namespace App\Services\Ok;

use App\Models\{OkAccount, OkAccountToken, OkApplication};
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Contracts\Encryption\DecryptException;
use RuntimeException;
use Throwable;

/** OK REST only. VK ID sign-in tokens are not assumed to be OK REST tokens. */
final class OkApi
{
    public static function signature(#[\SensitiveParameter] array $params, #[\SensitiveParameter] string $key): string
    {
        unset($params['access_token'],$params['session_key'],$params['sig']);
        ksort($params,SORT_STRING);
        $text='';
        foreach ($params as $name=>$value) $text.=$name.'='.$value;
        return md5($text.$key);
    }

    private function call(OkAccountToken $token, OkApplication $app, string $method, array $fields=[]): mixed
    {
        $params = ['method'=>$method,'application_key'=>$app->application_key,'format'=>'json','__online'=>'false'] + $fields;
        $params['access_token']=$token->access_token;
        $secret=filled($token->session_secret_key) ? $token->session_secret_key : md5($token->access_token.$app->client_secret);
        $params['sig']=self::signature($params,$secret);
        try {
            $response=Http::asForm()->acceptJson()->connectTimeout(5)->timeout(12)->withoutRedirecting()->post('https://api.ok.ru/fb.do',$params);
        } catch (Throwable) { throw new RuntimeException('network'); }
        $json=$response->json();
        $code=$response->header('invocation-error') ?: (is_array($json) ? ($json['error_code']??null) : null);
        if ($code !== null && ctype_digit((string)$code) && (int)$code!==0) throw new RuntimeException('api_'.(int)$code);
        if (!$response->successful() || $json===null) throw new RuntimeException('response');
        return $json;
    }

    /** A candidate must pass the same signed REST identity check before it can be persisted. */
    public function assertIdentity(OkAccountToken $token, OkApplication $app, string $expected): void
    {
        if (!filled($token->access_token) || !filled($app->application_key) ||
            (!filled($token->session_secret_key) && !filled($app->client_secret))) {
            throw new OkTokenException('missing');
        }
        try {
            $uid=$this->call($token,$app,'users.getLoggedInUser');
        } catch (RuntimeException $error) {
            throw new OkTokenException(preg_match('/^(api_[0-9]{1,9}|network|response)$/D',$error->getMessage()) ? $error->getMessage() : 'response');
        }
        if (!is_string($uid) && !is_int($uid)) throw new OkTokenException('response');
        if ((string)$uid!==$expected) throw new OkTokenException('identity_mismatch');
    }

    /** Permission is checked at the provider; a requested scope is not proof of a grant. */
    public function assertLongPermission(OkAccountToken $token, OkApplication $app): void
    {
        try {
            $permission=$this->call($token,$app,'users.hasAppPermission',['ext_perm'=>'LONG_ACCESS_TOKEN']);
        } catch (RuntimeException $error) {
            throw new OkTokenException(preg_match('/^(api_[0-9]{1,9}|network|response)$/D',$error->getMessage()) ? $error->getMessage() : 'response');
        }
        if ($permission!==true) throw new OkTokenException('no_long_permission');
    }

    public function touchSession(OkAccountToken $token, OkApplication $app): void
    {
        try {
            $result=$this->call($token,$app,'auth.touchSession');
        } catch (RuntimeException $error) {
            throw new OkTokenException(preg_match('/^(api_[0-9]{1,9}|network|response)$/D',$error->getMessage()) ? $error->getMessage() : 'response');
        }
        if ($result!==true) throw new OkTokenException('touch_failed');
    }

    /** Check the identity, optionally refresh account counters. Never log the body or keys. */
    public function check(int $owner,int $id,bool $profile=false): string
    {
        $token=OkAccountToken::query()->ownedBy($owner)->findOrFail($id);
        $account=OkAccount::query()->ownedBy($owner)->findOrFail($token->ok_account_id);
        $app=OkApplication::query()->ownedBy($owner)->find($token->ok_application_id);
        $status=trim((string)$account->okid)===''?'missing_identity':'missing'; $error=null; $changes=[];
        try {
            if ($status === 'missing_identity') {
                // No network request until the expected identity is available.
            } elseif (!filled($token->access_token)) {
                $error='missing_access_token';
            } elseif (!$app) {
                $error='missing_application';
            } elseif (!filled($app->application_key)) {
                $error='missing_application_key';
            } elseif (!filled($token->session_secret_key) && !filled($app->client_secret)) {
                $error='missing_signing_key';
            } else {
                $uid=$this->call($token,$app,'users.getLoggedInUser');
                if (!is_string($uid) && !is_int($uid)) throw new RuntimeException('response');
                $status=(string)$uid===(string)$account->okid ? 'valid' : 'mismatch';
                if ($status==='valid' && $profile) {
                    $data=$this->call($token,$app,'users.getInfo',['uids'=>$account->okid,'fields'=>'UID,NAME,FRIENDS_COUNT,FOLLOWERS_COUNT,HAS_PHONE,HAS_EMAIL,PIC128X128']);
                    $row=is_array($data) && count($data)===1 ? ($data[0]??null) : null;
                    if (!is_array($row) || (string)($row['uid']??'')!==$account->okid) throw new RuntimeException('response');
                    if (isset($row['name']) && is_string($row['name']) && mb_strlen($row['name'])<=100) $changes['username']=$row['name'];
                    foreach (['friends_count'=>'friends','followers_count'=>'followers'] as $from=>$to) {
                        if (isset($row[$from]) && is_scalar($row[$from]) && ctype_digit((string)$row[$from]) && (int)$row[$from]<=2147483647) $changes[$to]=(int)$row[$from];
                    }
                    foreach (['has_phone','has_email'] as $field) if (isset($row[$field]) && is_bool($row[$field])) $changes[$field]=$row[$field];
                    $photo=$row['pic128x128']??null;
                    if (is_string($photo) && strlen($photo)<=2048 && filter_var($photo,FILTER_VALIDATE_URL) && parse_url($photo,PHP_URL_SCHEME)==='https' && parse_url($photo,PHP_URL_USER)===null) $changes['image']=$photo;
                    $changes['profile_checked_at']=now();
                }
            }
        } catch (DecryptException) {
            $status='error'; $error='secret_decryption'; $changes=[];
        } catch (Throwable $e) {
            $error=$e instanceof RuntimeException && preg_match('/^(api_[0-9]+|network|response)$/D',$e->getMessage()) ? $e->getMessage() : 'response';
            if ($status !== 'valid') $status=in_array($error,['api_102','api_103'],true)?'invalid':'error';
            $changes=[];
        }
        // Recheck local identity and ciphertext after network I/O; concurrent edits must win.
        return DB::transaction(function () use ($owner,$token,$account,$app,$status,$error,$changes) {
            $current=OkAccount::query()->ownedBy($owner)->lockForUpdate()->find($account->id);
            $fresh=OkAccountToken::query()->ownedBy($owner)->lockForUpdate()->find($token->id);
            $currentApp=$app ? OkApplication::query()->ownedBy($owner)->lockForUpdate()->find($app->id) : null;
            if (!$fresh || !$current || $current->okid!==$account->okid ||
                ($app && (!$currentApp || $currentApp->getRawOriginal('client_secret')!==$app->getRawOriginal('client_secret') || $currentApp->application_key!==$app->application_key)) ||
                array_filter(['ok_account_id','ok_application_id','access_token','session_secret_key'],fn($field)=>$fresh->getRawOriginal($field)!==$token->getRawOriginal($field))) return 'stale';
            $fresh->forceFill(['status'=>$status,'check_error'=>$error,'checked_at'=>now()])->save();
            if ($changes) $current->forceFill($changes)->save();
            return $error && $status==='valid' ? 'partial' : $status;
        });
    }
}
