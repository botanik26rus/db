<?php

namespace App\Services\Telegram;

use App\Models\{TelegramAccount, TelegramAccountSession, TelegramApiSetting, TelegramBot, TelegramCommunity, User};
use Illuminate\Support\Facades\{Cache, DB, RateLimiter};
use Throwable;

final class AccountApi
{
    public const MESSAGES = [
        'saved'=>'Настройки API сохранены.',
        'no_settings'=>'Сначала настройте API ID и API Hash.',
        'settings_locked'=>'Сначала завершите или отмените все Telegram-сессии.',
        'busy'=>'Другая операция Telegram уже выполняется. Повторите позже.',
        'code_required'=>'Telegram отправил код. Откройте Telegram и введите его.',
        'password_required'=>'Введите облачный пароль двухэтапной проверки.',
        'authorized'=>'Авторизация подтверждена.',
        'logged_out'=>'Сессия Telegram завершена.',
        'discarded'=>'Локальная сессия удалена. При необходимости отзовите её также в Telegram → Устройства.',
        'unauthorized'=>'Сессия недействительна. Выполните авторизацию заново.',
        'identity_mismatch'=>'Telegram подтвердил другой аккаунт или изменился связанный номер. Ничего не импортировано.',
        'identity_conflict'=>'Telegram ID уже связан с другой локальной записью. Завершите сессию и устраните конфликт.',
        'invalid_code'=>'Неверный код подтверждения.',
        'invalid_password'=>'Неверный облачный пароль.',
        'expired'=>'Срок действия кода истёк. Запросите новый.',
        'phone_invalid'=>'Номер не подходит для входа в существующий аккаунт.',
        'rate_limited'=>'Telegram ограничил число запросов. Повторите позднее.',
        'unavailable'=>'MTProto недоступен. Проверьте установку Python и Telethon.',
        'connection_error'=>'Не удалось подключиться к серверу Telegram. Проверьте транспорт и доступность сети.',
        'error'=>'Операция Telegram не выполнена. Данные не изменены.',
        'no_phone'=>'Сначала привяжите номер телефона для входа в Telegram.',
        'tokens_bridge_error'=>'Ошибка запроса к BotFather (MTProto). Повторите для одного бота; сохранённые токены не заменены.',
        'tokens_prepare_error'=>'Не удалось подготовить импорт токенов. Проверьте авторизацию и список ботов.',
        'tokens_storage_error'=>'Не удалось сохранить результат импорта токенов в базе. Изменения отменены.',
        'tokens_response_invalid'=>'Получен некорректный результат импорта токенов. Данные не сохранены.',
        'tokens_peer_error'=>'Не удалось открыть официальный BotFather.',
        'tokens_peer_unverified'=>'Не удалось подтвердить подлинность BotFather.',
        'tokens_menu_timeout'=>'BotFather не ответил вовремя. Повторите позднее для одного бота.',
        'tokens_bot_missing'=>'Бот не найден на текущей странице меню BotFather. Попробуйте индивидуальное действие или ручное получение.',
        'tokens_detail_missing'=>'BotFather не показал кнопку API Token.',
        'tokens_value_missing'=>'BotFather не вернул токен с ожидаемым ID.',
        'tokens_not_owned'=>'Telegram не подтвердил бота в списке управляемых аккаунтом.',
        'tokens_menu_error'=>'Не удалось прочитать меню BotFather.',
        'tokens_done'=>'У импортированных ботов уже есть токены или отсутствуют подтверждённые ID.',
        'wrong_stage'=>'Сначала авторизуйте аккаунт или завершите текущий этап входа.',
    ];

    private const TOKEN_ISSUES = ['tokens_response_invalid','tokens_peer_error','tokens_peer_unverified',
        'tokens_menu_timeout','tokens_bot_missing','tokens_detail_missing','tokens_value_missing','tokens_not_owned','tokens_menu_error'];

    public function __construct(private MtprotoTransport $transport) {}

    private function locked(int $owner, callable $action, string $failure = 'error'): array
    {
        try {
            // Serialize all MTProto operations and API settings changes for one owner.
            $lock = Cache::lock('telegram-api-owner:'.$owner,90);
            if (!$lock->get()) return ['status'=>'busy'];
            try { return $action(); } finally { $lock->release(); }
        } catch (Throwable) {
            // Neither provider response, encrypted data, request body nor SQL context is logged.
            return ['status'=>$failure];
        }
    }

    public function configure(int $owner, #[\SensitiveParameter] string $id, #[\SensitiveParameter] string $hash): array
    {
        if (!TelegramApiSetting::validId($id) || !TelegramApiSetting::validHash($hash)) return ['status'=>'error'];
        return $this->locked($owner,function () use ($owner,$id,$hash) {
            return DB::transaction(function () use ($owner,$id,$hash) {
                User::query()->whereKey($owner)->lockForUpdate()->firstOrFail();
                $setting = TelegramApiSetting::query()->ownedBy($owner)->first();
                if ($setting && $setting->api_id === $id && $setting->api_hash === strtolower($hash)) return ['status'=>'saved'];
                if (TelegramAccountSession::query()->ownedBy($owner)->exists()) return ['status'=>'settings_locked'];
                $setting ??= new TelegramApiSetting();
                $setting->user_id = $owner;
                $setting->fill(['api_id'=>$id,'api_hash'=>strtolower($hash)])->save();
                return ['status'=>'saved'];
            });
        });
    }

    public function account(int $owner, int $id): TelegramAccount
    {
        return TelegramAccount::query()->ownedBy($owner)
            ->where(fn ($query) => $query->whereNull('phone_number_id')->orWhereHas('phoneNumber',fn ($phone) => $phone->ownedBy($owner)->whereNotNull('number')->where('type','!=','adapter')))
            ->where(fn ($query) => $query->whereNull('email_account_id')->orWhereHas('emailAccount',fn($query)=>$query->ownedBy($owner)))
            ->findOrFail($id);
    }

    /** Return only public state labels; never return the decrypted session to a page. */
    public function stage(int $owner, int $id): string
    {
        try {
            $record = TelegramAccountSession::query()->ownedBy($owner)->where('telegram_account_id',$id)->first();
            $state = $record?->state;
            if (!$state) return 'none';
            $stage = $state['stage'] ?? 'none';
            if ($stage !== 'authorized' && ($state['expires'] ?? 0) <= now()->timestamp) return 'expired';
            return in_array($stage,['code_required','password_required','authorized'],true) ? $stage : 'none';
        } catch (Throwable) { return 'error'; }
    }

    public function operate(int $owner, int $id, string $operation, #[\SensitiveParameter] ?string $input=null): array
    {
        return $this->locked($owner,function () use ($owner,$id,$operation,$input) {
            $account = $this->account($owner,$id);
            $record = TelegramAccountSession::query()->ownedBy($owner)->where('telegram_account_id',$id)->first();
            if ($operation === 'discard') {
                $record?->delete();
                return ['status'=>'discarded'];
            }
            $phone = $account->phoneNumber?->number;
            if (!$phone) return ['status'=>'no_phone'];
            $setting = TelegramApiSetting::query()->ownedBy($owner)->first();
            if (!$setting || !TelegramApiSetting::validId($setting->api_id) || !TelegramApiSetting::validHash($setting->api_hash)) return ['status'=>'no_settings'];
            $state = $record?->state ?? [];
            $stage = $state['stage'] ?? 'none';
            $fingerprint = hash('sha256',$setting->api_id.':'.$setting->api_hash);
            $bound = ($state['phone'] ?? null) === $phone && ($state['fingerprint'] ?? null) === $fingerprint;
            if ($operation === 'send_code') {
                if ($record && ($stage === 'authorized' || ($state['expires'] ?? 0)>now()->timestamp)) return ['status'=>'wrong_stage'];
                if (RateLimiter::tooManyAttempts('telegram-send-code:'.$owner.':'.$id,3)) return ['status'=>'rate_limited'];
                RateLimiter::hit('telegram-send-code:'.$owner.':'.$id,300);
                $state = [];
            } else {
                if (!$record || !$bound) return ['status'=>$record?'identity_mismatch':'wrong_stage'];
                if ($stage !== 'authorized' && ($state['expires'] ?? 0)<=now()->timestamp) return ['status'=>'expired'];
                if (($operation === 'code' && $stage !== 'code_required') || ($operation === 'password' && $stage !== 'password_required') ||
                    (in_array($operation,['check','bots','tokens','communities','logout'],true) && $stage !== 'authorized')) return ['status'=>'wrong_stage'];
                if (in_array($operation,['code','password'],true)) {
                    $key = 'telegram-auth-attempt:'.$owner.':'.$id;
                    if (RateLimiter::tooManyAttempts($key,8)) return ['status'=>'rate_limited'];
                    RateLimiter::hit($key,300);
                }
            }
            if (!in_array($operation,['send_code','code','password','check','bots','tokens','communities','logout'],true)) return ['status'=>'error'];
            if ($operation === 'code' && (!is_string($input) || !preg_match('/^[0-9]{3,12}$/D',$input))) return ['status'=>'invalid_code'];
            if ($operation === 'password' && (!is_string($input) || $input === '' || strlen($input)>4096)) return ['status'=>'invalid_password'];
            $payload = ['operation'=>$operation,'api_id'=>$setting->api_id,'api_hash'=>$setting->api_hash,'phone'=>$phone,
                'session'=>$state['session'] ?? null,'expected_id'=>$state['id'] ?? $account->telegram_id,
                'code_hash'=>$state['code_hash'] ?? null];
            if ($operation === 'code') $payload['code'] = $input;
            if ($operation === 'password') $payload['password'] = $input;
            if ($operation === 'tokens') {
                $candidates = $account->bots()->ownedBy($owner)->whereNull('bot_token')->whereNotNull('bot_id')->whereNotNull('username');
                if ($input !== null) $candidates->where('bot_id',$input);
                $payload['bot_ids'] = $candidates->orderBy('id')->limit(3)->pluck('bot_id')->map(fn ($value)=>(string)$value)->all();
                if (!$payload['bot_ids']) return ['status'=>'tokens_done'];
            }
            $response = $this->transport->call($payload);
            $status = $response['status'] ?? 'error';
            if ($status === 'logged_out' && $operation === 'logout') {
                $record?->delete();
                return ['status'=>'logged_out'];
            }
            if ($status === 'unauthorized' && $stage === 'authorized') {
                $record?->delete();
                return ['status'=>'unauthorized'];
            }
            if ($status === 'expired' && $stage !== 'authorized') {
                $record?->delete();
                return ['status'=>'expired'];
            }
            if (!in_array($status,['authorized','code_required','password_required'],true)) return ['status'=>isset(self::MESSAGES[$status])?$status:'error'];
            if (!is_string($response['session'] ?? null) || strlen($response['session'])<40 || strlen($response['session'])>4096) return ['status'=>$operation==='tokens'?'tokens_response_invalid':'error'];
            if ($status === 'code_required' && ($operation !== 'send_code' || !is_string($response['code_hash'] ?? null) || strlen($response['code_hash'])>1024)) return ['status'=>'error'];
            if ($status === 'password_required' && $operation !== 'code') return ['status'=>'error'];
            if ($status === 'authorized' && (!self::validIdentity($response['id'] ?? null) || ($response['phone'] ?? null)!==$phone ||
                ($payload['expected_id'] !== null && (string)$payload['expected_id'] !== $response['id']))) return ['status'=>'identity_mismatch'];

            try {
                return DB::transaction(function () use ($owner,$id,$phone,$account,$fingerprint,$record,$response,$operation,$status,$state,$payload) {
                    User::query()->whereKey($owner)->lockForUpdate()->firstOrFail();
                    $fresh = $this->account($owner,$id);
                    if ($fresh->phoneNumber?->number !== $phone || (string)$fresh->telegram_id !== (string)$account->telegram_id) return ['status'=>'identity_mismatch'];
                    $entry = $record ?? new TelegramAccountSession();
                    $entry->user_id = $owner;
                    $entry->telegram_account_id = $id;
                    $next = ['stage'=>$status,'phone'=>$phone,'fingerprint'=>$fingerprint,'session'=>$response['session']];
                    if ($status !== 'authorized') {
                        $next['expires'] = $operation === 'send_code' ? now()->addMinutes(10)->timestamp : ($state['expires'] ?? now()->addMinutes(10)->timestamp);
                        if ($status === 'code_required') $next['code_hash'] = $response['code_hash'];
                        $entry->state = $next;
                        $entry->save();
                        return ['status'=>$status];
                    }
                    $next['id'] = $response['id'];
                    $entry->state = $next;
                    $entry->save();
                    if (TelegramAccount::query()->ownedBy($owner)->where('telegram_id',$response['id'])->whereKeyNot($id)->exists()) return ['status'=>'identity_conflict'];
                    $fresh->telegram_id = $response['id'];
                    $username = $response['username'] ?? null;
                    if (array_key_exists('username',$response) && ($username === null || (is_string($username) && preg_match('/^[A-Za-z0-9_]{1,64}$/D',$username)))) $fresh->username = $username;
                    if (array_key_exists('profile_name',$response) && ($response['profile_name'] === null || (is_string($response['profile_name']) && mb_strlen($response['profile_name'])<=255))) $fresh->profile_name = $response['profile_name'];
                    if (is_bool($response['is_premium'] ?? null)) $fresh->is_premium = $response['is_premium'];
                    $fresh->save();
                    if ($operation === 'tokens') {
                        $result = $this->importTokens($fresh,$payload['bot_ids'],$response['tokens'] ?? null);
                        $issue = $response['token_issue'] ?? null;
                        if ($result['skipped']>0 && is_string($issue) && in_array($issue,self::TOKEN_ISSUES,true)) $result['issue'] = $issue;
                        return $result;
                    }
                    if ($operation === 'bots') return $this->importBots($fresh,$response['bots'] ?? null);
                    if ($operation === 'communities') return $this->importCommunities($fresh,$response['communities'] ?? null,($response['partial'] ?? false)===true);
                    return ['status'=>'authorized'];
                });
            } catch (Throwable $e) {
                if ($operation === 'tokens') return ['status'=>'tokens_storage_error'];
                throw $e;
            }
        }, $operation==='tokens'?'tokens_prepare_error':'error');
    }

    private static function validIdentity(mixed $id): bool
    {
        return is_string($id) && preg_match('/^[1-9][0-9]{0,17}$/D',$id)===1;
    }

    private function importTokens(TelegramAccount $account,array $requested, #[\SensitiveParameter] mixed $rows): array
    {
        if (!is_array($rows) || !array_is_list($rows) || count($rows)>count($requested)) throw new \RuntimeException('Invalid token response');
        $saved = 0;
        $seen = [];
        foreach ($rows as $row) {
            $id = $row['id'] ?? null;
            $token = $row['token'] ?? null;
            if (!self::validIdentity($id) || !in_array($id,$requested,true) || isset($seen[$id]) ||
                !TelegramBot::validToken($token) || explode(':',$token,2)[0] !== $id) throw new \RuntimeException('Invalid token response');
            $seen[$id] = true;
            $bot = $account->bots()->ownedBy($account->user_id)->where('bot_id',$id)->whereNull('bot_token')->lockForUpdate()->first();
            if (!$bot) continue;
            $bot->bot_token = $token;
            $bot->save();
            $saved++;
        }
        return ['status'=>'tokens_imported','saved'=>$saved,'skipped'=>count($requested)-$saved];
    }

    private function importBots(TelegramAccount $account, mixed $rows): array
    {
        if (!is_array($rows) || !array_is_list($rows) || count($rows)>10000) throw new \RuntimeException('Invalid bot list');
        $created = $updated = $skipped = 0;
        $seen = [];
        foreach ($rows as $data) {
            if (!is_array($data) || !self::validIdentity($data['id'] ?? null) || isset($seen[$data['id']])) throw new \RuntimeException('Invalid bot identity');
            $seen[$data['id']] = true;
            $name = $data['name'] ?? null;
            $username = $data['username'] ?? null;
            if (($name!==null && (!is_string($name)||mb_strlen($name)>255)) || ($username!==null && (!is_string($username)||!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$username)))) throw new \RuntimeException('Invalid bot profile');
            $bot = TelegramBot::query()->ownedBy($account->user_id)->where('bot_id',$data['id'])->first();
            if ($bot && (string)$bot->telegram_account_id !== (string)$account->id) { $skipped++; continue; }
            if (!$bot) {
                // A manual token may exist without a previously successful getMe.
                // Match only the numeric token prefix, within this account; never guess by username.
                $matches = [];
                foreach ($account->bots()->ownedBy($account->user_id)->whereNull('bot_id')->get() as $manual) {
                    try {
                        if (TelegramBot::validToken($manual->bot_token) && explode(':',$manual->bot_token,2)[0] === $data['id']) $matches[]=$manual;
                    } catch (Throwable) { /* Unreadable token: never overwrite it. */ }
                }
                if (count($matches)>1) { $skipped++; continue; }
                $bot = $matches[0] ?? new TelegramBot();
                if (!$bot->exists) {
                    $bot->user_id = $account->user_id;
                    $bot->telegram_account_id = $account->id;
                }
            }
            $new = !$bot->exists;
            $bot->forceFill(['bot_id'=>$data['id'],'name'=>$name,'username'=>$username])->save();
            $new ? $created++ : $updated++;
        }
        return ['status'=>'imported','created'=>$created,'updated'=>$updated,'skipped'=>$skipped];
    }

    private function importCommunities(TelegramAccount $account, mixed $rows, bool $partial): array
    {
        if (!is_array($rows) || !array_is_list($rows) || count($rows)>2000) throw new \RuntimeException('Invalid community list');
        $created = $updated = 0;
        $seen = [];
        foreach ($rows as $data) {
            if (!is_array($data) || !self::validIdentity($data['id'] ?? null) ||
                !in_array($data['peer_kind'] ?? null,['channel','chat'],true) ||
                !in_array($data['kind'] ?? null,['channel','group'],true) ||
                ($data['peer_kind']==='chat' && $data['kind']!=='group') ||
                !in_array($data['role'] ?? null,['owner','admin','member'],true) ||
                !is_string($data['title'] ?? null) || trim($data['title'])==='' || mb_strlen($data['title'])>255 ||
                (($data['username'] ?? null)!==null && (!is_string($data['username'])||!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$data['username'])))) throw new \RuntimeException('Invalid community profile');
            $key = $data['peer_kind'].':'.$data['id'];
            if (isset($seen[$key])) continue;
            $seen[$key]=true;
            $row = $account->communities()->ownedBy($account->user_id)->where('peer_kind',$data['peer_kind'])->where('peer_id',$data['id'])->first();
            $new = !$row;
            if (!$row) {
                $row = new TelegramCommunity();
                $row->user_id = $account->user_id;
                $row->telegram_account_id = $account->id;
                $row->peer_kind = $data['peer_kind'];
                $row->peer_id = $data['id'];
            }
            $row->forceFill(['kind'=>$data['kind'],'title'=>$data['title'],'username'=>$data['username']??null,'role'=>$data['role'],'synced_at'=>now()])->save();
            $new ? $created++ : $updated++;
        }
        return ['status'=>'imported','created'=>$created,'updated'=>$updated,'skipped'=>0,'partial'=>$partial];
    }
}
