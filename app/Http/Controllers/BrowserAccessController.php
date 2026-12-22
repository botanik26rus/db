<?php

namespace App\Http\Controllers;

use App\Services\BrowserAccess\Accounts;
use Illuminate\Http\Request;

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
        return $this->json(['csrf'=>$request->session()->token(),'user'=>$request->user()->name,'version'=>3]);
    }

    public function counts(Request $request, Accounts $accounts)
    {
        $this->extension($request,true);
        return $this->json(['counts'=>(object)$accounts->counts($request->user())]);
    }

    private function origin(Request $request): string
    {
        $origin=$request->input('origin');
        abort_unless(is_string($origin) && Accounts::siteOrigin($origin)===$origin,422,'Некорректный адрес сайта.');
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

}
