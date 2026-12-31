<?php

namespace App\Http\Controllers;

use App\Filament\Resources\TelegramAccountResource;
use App\Models\{TelegramApiSetting, TelegramAccount};
use App\Services\Telegram\AccountApi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Throwable;

final class TelegramSessionController
{
    private function privateResponse($response)
    {
        return $response->header('Cache-Control','no-store, private')->header('Referrer-Policy','no-referrer')->header('X-Frame-Options','DENY')
            ->header('Content-Security-Policy',"default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
    }

    private function ready(int $owner): bool
    {
        try {
            $settings = TelegramApiSetting::query()->ownedBy($owner)->first();
            return $settings && TelegramApiSetting::validId($settings->api_id) && TelegramApiSetting::validHash($settings->api_hash);
        } catch (Throwable) { return false; }
    }

    public function settings(Request $request)
    {
        Gate::authorize('viewAny',TelegramAccount::class);
        return $this->privateResponse(response()->view('telegram.settings',[
            'configured'=>$this->ready($request->user()->id),
            'back'=>TelegramAccountResource::getUrl('index',isAbsolute:false,panel:'admin'),
        ]));
    }

    public function saveSettings(Request $request, AccountApi $api)
    {
        Gate::authorize('viewAny',TelegramAccount::class);
        // No validate()/withInput(): API secrets must never reach old input or session flash.
        $id = $request->input('api_id');
        $hash = $request->input('api_hash');
        $result = TelegramApiSetting::validId($id) && TelegramApiSetting::validHash($hash)
            ? $api->configure($request->user()->id,$id,$hash) : ['status'=>'error'];
        $message = $result['status']==='error' ? 'Проверьте API ID и API Hash. Оба поля должны быть заполнены корректно.' : $this->message($result);
        return $this->privateResponse(redirect()->route('telegram.settings')->with('telegram_notice',$message));
    }

    public function show(Request $request, int $account, AccountApi $api)
    {
        $record = $api->account($request->user()->id,$account);
        Gate::authorize('update',$record);
        return $this->privateResponse(response()->view('telegram.session',[
            'account'=>$record,'phone'=>$record->phoneNumber?->number,
            'stage'=>$api->stage($request->user()->id,$account),
            'configured'=>$this->ready($request->user()->id),
            'back'=>TelegramAccountResource::getUrl('edit',['record'=>$record],isAbsolute:false,panel:'admin'),
        ]));
    }

    public function operate(Request $request, int $account, AccountApi $api)
    {
        $record = $api->account($request->user()->id,$account);
        Gate::authorize('update',$record);
        $operation = $request->input('operation');
        abort_unless(is_string($operation) && in_array($operation,['send_code','code','password','check','bots','tokens','communities','logout','discard'],true),422);
        if ($operation==='discard' && $request->input('confirm')!=='yes') {
            return $this->privateResponse(redirect()->route('telegram.session.show',['account'=>$account])->with('telegram_notice','Подтвердите удаление локальной сессии.'));
        }
        $input = in_array($operation,['code','password'],true) ? $request->input($operation) : null;
        $result = $api->operate($request->user()->id,$account,$operation,is_string($input)?$input:null);
        return $this->privateResponse(redirect()->route('telegram.session.show',['account'=>$account])->with('telegram_notice',$this->message($result)));
    }

    public function message(array $result): string
    {
        if (($result['status'] ?? null)==='tokens_imported') return sprintf('Сохранено токенов: %d; не получено: %d. Действующие сохранённые токены не заменены.',$result['saved'],$result['skipped']).(isset(AccountApi::MESSAGES[$result['issue']??''])?' '.AccountApi::MESSAGES[$result['issue']]:'');
        if (($result['status'] ?? null)==='imported') {
            return sprintf('Добавлено: %d; обновлено: %d; пропущено: %d.%s',$result['created'],$result['updated'],$result['skipped'],
                !empty($result['partial'])?' Достигнут лимит просмотра диалогов; список неполный.':'');
        }
        return AccountApi::MESSAGES[$result['status'] ?? 'error'] ?? AccountApi::MESSAGES['error'];
    }
}
