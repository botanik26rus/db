<?php
namespace App\Http\Controllers;

use App\Models\{VkAccount,VkApplication};
use App\Services\Vk\{VkOAuth,VkApiException};
use App\Filament\Resources\VkAccountResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache,Gate};
use Filament\Notifications\Notification;

final class VkOAuthController
{
    public function choose(Request $request)
    {
        $data=$request->validate(['account'=>'nullable|integer']);
        $target=isset($data['account']) ? VkAccount::query()->ownedBy($request->user()->id)->findOrFail($data['account']) : null;
        if ($target) Gate::authorize('update',$target); else Gate::authorize('create',VkAccount::class);
        return response()->view('vk.oauth-choose',['target'=>$target,'applications'=>VkApplication::query()->ownedBy($request->user()->id)->orderBy('name')->get(['id','name','mode','client_id','scope']),'back'=>VkAccountResource::getUrl('index',isAbsolute:false,panel:'admin'),'create'=>\App\Filament\Resources\VkApplicationResource::getUrl('create',isAbsolute:false,panel:'admin')])->header('Cache-Control','no-store');
    }
    public function start(Request $request,VkOAuth $oauth)
    {
        $data=$request->validate(['application'=>'required|integer','account'=>'nullable|integer','primary'=>'nullable|boolean']);
        $app=VkApplication::query()->ownedBy($request->user()->id)->findOrFail($data['application']);
        Gate::authorize('view',$app);
        $target=isset($data['account']) ? VkAccount::query()->ownedBy($request->user()->id)->findOrFail($data['account']) : null;
        if ($target) Gate::authorize('update',$target); else Gate::authorize('create',VkAccount::class);
        abort_unless(str_starts_with(VkOAuth::callback(),'https://') || app()->environment('local','testing'),400,'Для OAuth требуется HTTPS: укажите публичный HTTPS-адрес проекта в APP_URL (.env) и очистите кеш конфигурации Laravel.');
        $state=VkOAuth::random(); $verifier=VkOAuth::random();
        // Bound to the authenticated session; no application secret is sent to browser.
        $request->session()->put('vk_oauth',['state'=>$state,'verifier'=>$verifier,'owner'=>$request->user()->id,'application'=>$app->id,'client_id'=>$app->client_id,'mode'=>$app->mode,'requested_scope'=>$app->requestedScope(),'target'=>$target?->id,'primary'=>(bool)($data['primary']??false),'expires'=>now()->addMinutes(10)->timestamp]);
        $url=$oauth->authorizeUrl($app,$state,$verifier);
        if ($app->usesBlankRedirect()) {
            // VK's standalone redirect is on VK's origin; the owner completes the flow manually.
            return response()->view('vk.oauth-classic-blank',['authorizeUrl'=>$url,'back'=>VkAccountResource::getUrl('index',isAbsolute:false,panel:'admin')])
                ->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer')->header('X-Frame-Options','DENY');
        }
        return redirect()->away($url)->header('Referrer-Policy','no-referrer')->header('Cache-Control','no-store');
    }
    public function callback(Request $request,VkOAuth $oauth)
    {
        if ($request->query('code')===null && $request->query('error')===null) {
            // Legacy response lives in the URL fragment; only a same-origin POST may consume it.
            return response()->view('vk.oauth-callback')->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer')->header('X-Frame-Options','DENY');
        }
        return $this->finish($request,$oauth,'vkid');
    }
    public function legacy(Request $request,VkOAuth $oauth) { return $this->finish($request,$oauth,'classic'); }
    private function finish(Request $request,VkOAuth $oauth,string $mode)
    {
        $state=$request->input('state'); $pending=$request->session()->get('vk_oauth');
        try {
            if (!is_array($pending) || !is_string($state) || !hash_equals($pending['state'],$state) || $pending['owner']!==$request->user()->id || $pending['expires']<now()->timestamp || $pending['mode']!==$mode) throw new VkApiException('oauth_state');
            // Atomic one-use marker even when duplicate requests arrive together.
            if (!Cache::add('vk-oauth-used:'.hash('sha256',$state),true,now()->addMinutes(15))) throw new VkApiException('oauth_state');
            $request->session()->forget('vk_oauth');
            if ($request->input('error')) throw new VkApiException('oauth_denied');
            $app=VkApplication::query()->ownedBy($pending['owner'])->findOrFail($pending['application']);
            if ($app->client_id!==$pending['client_id'] || $app->mode!==$mode) throw new VkApiException('oauth_app_changed');
            Gate::authorize('view',$app);
            if ($pending['target']) Gate::authorize('update',VkAccount::query()->ownedBy($pending['owner'])->findOrFail($pending['target'])); else Gate::authorize('create',VkAccount::class);
            if ($mode==='vkid') {
                $code=$request->query('code'); $device=$request->query('device_id');
                if (!is_string($code)||!is_string($device)||$code===''||$device===''||strlen($code)>4096||strlen($device)>1024) throw new VkApiException('oauth_missing_code');
                [$body,$profile,$device]=$oauth->exchange($app,$code,$device,$state,$pending['verifier']);
            } else {
                [$body,$profile,$device]=$oauth->legacy($app,$request->only(['access_token','user_id','email','expires_in','scope']));
            }
            $account=$oauth->store($pending['owner'],$app,$pending['target'],$pending['primary'],$body,$profile,$device,$pending['requested_scope']??null);
            Notification::make()->title('Токен ВКонтакте сохранён')->success()->send();
            if (config('vk_monitor.enabled')) {
                $entry=$account->oauthTokens()->ownedBy($account->user_id)->where('vk_application_id',$app->id)->first();
                if ($entry) \App\Jobs\MonitorVkApplicationToken::dispatch((int)$account->user_id,(int)$account->id,(int)$entry->id);
            }
            return redirect()->away(VkAccountResource::getUrl('edit',['record'=>$account],isAbsolute:false,panel:'admin'))->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer');
        } catch (\Throwable $e) {
            // Never flash input, report provider bodies, or log request/SQL exceptions here.
            $reason=$e instanceof VkApiException ? $e->reason : 'oauth_failed';
            Notification::make()->title('Не удалось сохранить токен ВК')->body($reason)->danger()->send();
            return redirect()->away(VkAccountResource::getUrl('index',isAbsolute:false,panel:'admin'))->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer');
        }
    }
}
