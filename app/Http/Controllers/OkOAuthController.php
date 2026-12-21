<?php

namespace App\Http\Controllers;

use App\Filament\Resources\{OkAccountResource, OkApplicationResource};
use App\Models\{OkAccount, OkAccountToken, OkApplication};
use App\Services\Ok\{OkOAuth, OkTokenException};
use Filament\Notifications\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache, Gate};

final class OkOAuthController
{
    private function account(Request $request,int $id): OkAccount
    {
        $record=OkAccount::query()->ownedBy($request->user()->id)->findOrFail($id);
        Gate::authorize('update',$record);
        return $record;
    }

    private function application(Request $request,int $id): OkApplication
    {
        $record=OkApplication::query()->ownedBy($request->user()->id)->findOrFail($id);
        Gate::authorize('view',$record);
        return $record;
    }

    private function back(?OkAccount $account=null): string
    {
        return $account ? OkAccountResource::getUrl('edit',['record'=>$account],isAbsolute:false,panel:'admin')
            : OkAccountResource::getUrl('index',isAbsolute:false,panel:'admin');
    }

    public function choose(Request $request)
    {
        Gate::authorize('create',OkAccountToken::class);
        $data=$request->validate(['account'=>'nullable|integer','application'=>'nullable|integer']);
        $account=isset($data['account']) ? $this->account($request,(int)$data['account']) : null;
        $application=isset($data['application']) ? $this->application($request,(int)$data['application']) : null;
        $owner=$request->user()->id;
        return response()->view('ok.oauth-choose',[
            'target'=>$account,'fixedApp'=>$application,
            'accounts'=>$account ? collect([$account]) : OkAccount::query()->ownedBy($owner)->orderBy('okid')->get(['id','okid','username']),
            'applications'=>$application ? collect([$application]) : OkApplication::query()->ownedBy($owner)->orderBy('name')->get(['id','name','client_id','scope']),
            'back'=>$account ? $this->back($account) : ($application ? OkApplicationResource::getUrl('edit',['record'=>$application],isAbsolute:false,panel:'admin') : $this->back()),
            'createApp'=>OkApplicationResource::getUrl('create',isAbsolute:false,panel:'admin'),
            'callback'=>OkOAuth::callback(),
        ])->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer')->header('X-Frame-Options','DENY');
    }

    public function start(Request $request,OkOAuth $oauth)
    {
        Gate::authorize('create',OkAccountToken::class);
        $data=$request->validate(['account'=>'required|integer','application'=>'required|integer']);
        $account=$this->account($request,(int)$data['account']);
        $app=$this->application($request,(int)$data['application']);
        try {
            $state=OkOAuth::random();
            $identity=OkOAuth::identity($account);
            $url=$oauth->authorizeUrl($app,$state);
            // Never put tokens, passwords or app secret into the browser/session state.
            $request->session()->put('ok_oauth',[
                'state'=>$state,'owner'=>$request->user()->id,'account'=>$account->id,'application'=>$app->id,
                'identity'=>$identity,'fingerprint'=>OkOAuth::fingerprint($app),'callback'=>OkOAuth::callback(),
                'expires'=>now()->addMinutes(10)->timestamp,
            ]);
            return redirect()->away($url)->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer');
        } catch (\Throwable $error) {
            Notification::make()->title('Не удалось начать OAuth ОК')
                ->body(OkTokenException::label($error instanceof OkTokenException ? $error->reason : 'response'))->danger()->send();
            return redirect()->route('ok.oauth.choose',['account'=>$account->id,'application'=>$app->id])
                ->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer');
        }
    }

    public function callback(Request $request,OkOAuth $oauth)
    {
        $account=null;
        try {
            $pending=$request->session()->get('ok_oauth');
            $state=$request->query('state');
            if (!is_array($pending) || !is_string($state) || !hash_equals((string)($pending['state']??''),$state)
                || ($pending['owner']??null)!==$request->user()->id || ($pending['expires']??0)<now()->timestamp
                || ($pending['callback']??null)!==OkOAuth::callback()) throw new OkTokenException('state');
            if (!Cache::add('ok-oauth-used:'.hash('sha256',$state),true,now()->addMinutes(15))) throw new OkTokenException('state');
            $request->session()->forget('ok_oauth');
            Gate::authorize('create',OkAccountToken::class);
            $account=$this->account($request,(int)$pending['account']);
            $app=$this->application($request,(int)$pending['application']);
            if ($request->query('error')!==null) throw new OkTokenException('denied');
            $code=$request->query('code');
            if (!is_string($code) || trim($code)==='' || strlen($code)>4096) throw new OkTokenException('code');
            $oauth->obtain((int)$request->user()->id,$account->id,$app->id,$pending['identity'],$pending['fingerprint'],$code);
            Notification::make()->title('Токен Одноклассников получен')->body('OK ID подтверждён. Новый токен сохранён отдельно.')->success()->send();
        } catch (\Throwable $error) {
            // Callback parameters, provider bodies and exception details must not be flashed or logged by this handler.
            $reason=$error instanceof OkTokenException ? $error->reason : 'response';
            Notification::make()->title('Не удалось получить токен ОК')->body(OkTokenException::label($reason))->danger()->send();
        }
        return redirect()->away($this->back($account))->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer');
    }
}
