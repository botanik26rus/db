<?php

namespace App\Http\Controllers;

use App\Services\BrowserAccess\Accounts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Gate;

final class BrowserAccessController extends Controller
{
    private function json(array $data)
    {
        return response()->json($data)->header('Cache-Control','no-store, private')->header('Pragma','no-cache')->header('X-Content-Type-Options','nosniff');
    }

    private function extension(Request $request, bool $csrf=false): void
    {
        abort_unless($request->header('X-Panel-Browser-Access') === '1',403);
        if ($csrf) abort_unless(hash_equals($request->session()->token(), (string)$request->header('X-CSRF-TOKEN')),419);
    }

    public function session(Request $request)
    {
        $this->extension($request);
        return $this->json(['csrf'=>$request->session()->token(),'user'=>$request->user()->name,'version'=>1]);
    }

    public function counts(Request $request, Accounts $accounts)
    {
        $this->extension($request,true);
        return $this->json(['counts'=>(object)$accounts->counts($request->user())]);
    }

    private function origin(Request $request): string
    {
        $origin=$request->input('origin');
        abort_unless(is_string($origin) && Accounts::origin($origin)===$origin,422,'Некорректный адрес сайта.');
        return $origin;
    }

    public function matches(Request $request, Accounts $accounts)
    {
        $this->extension($request,true);
        return $this->json(['accounts'=>$accounts->matches($request->user(),$this->origin($request))]);
    }

    public function reveal(Request $request, Accounts $accounts)
    {
        $this->extension($request,true);
        $data=$request->validate(['source'=>'required|string|max:30','id'=>'required|integer|min:1']);
        return $this->json($accounts->reveal($request->user(),$data['source'],(int)$data['id'],$this->origin($request)));
    }

    public function update(Request $request, Accounts $accounts, string $source, int $id)
    {
        $record=$accounts->record($request->user(),$source,$id);
        Gate::forUser($request->user())->authorize('update',$record);
        $rules=['browser_enabled'=>'required|boolean','browser_url'=>'nullable|string|max:2048'];
        if ($source==='registrar') $rules+=['browser_login'=>'nullable|string|max:255','browser_password'=>'nullable|string|max:4096','clear_password'=>'nullable|boolean'];
        $validator=Validator::make($request->all(),$rules);
        $validator->after(function ($v) use ($request) {
            $url=$request->input('browser_url');
            if ($url!==null && (!is_string($url) || Accounts::origin($url)===null)) $v->errors()->add('browser_url','Укажите точный HTTPS-адрес.');
        });
        if ($validator->fails()) return back()->withErrors($validator); // never flash input
        $data=$validator->validated();
        $record->forceFill(['browser_enabled'=>(bool)$data['browser_enabled'],'browser_url'=>Accounts::origin($data['browser_url']??null)]);
        if ($source==='registrar') {
            $record->browser_login=$data['browser_login']??null;
            if ($data['clear_password']??false) $record->browser_password=null;
            elseif (isset($data['browser_password']) && $data['browser_password']!=='') $record->browser_password=$data['browser_password'];
        }
        $record->save();
        return back()->with('browser_access_status','Настройки сохранены.');
    }

    public function source(Request $request, Accounts $accounts, string $source)
    {
        $data=$request->validate(['enabled'=>'required|boolean']);
        $accounts->setSource($request->user(),$source,(bool)$data['enabled']);
        return back()->with('browser_access_status','Настройки группы сохранены.');
    }
}
