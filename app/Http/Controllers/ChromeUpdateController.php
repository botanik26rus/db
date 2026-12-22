<?php

namespace App\Http\Controllers;

use App\Services\Browser\ChromeRelease;

final class ChromeUpdateController extends Controller
{
    public function manifest(ChromeRelease $release)
    {
        $data = $release->current();
        abort_unless($data, 404);
        $url = htmlspecialchars($data['url'].'/chrome-updates/'.$data['version'].'.crx', ENT_XML1 | ENT_QUOTES, 'UTF-8');
        return response('<?xml version="1.0" encoding="UTF-8"?><gupdate xmlns="http://www.google.com/update2/response" protocol="2.0"><app appid="'.$data['id'].'"><updatecheck codebase="'.$url.'" version="'.$data['version'].'"/></app></gupdate>', 200, ['Content-Type'=>'application/xml', 'Cache-Control'=>'no-cache']);
    }

    public function download(string $version, ChromeRelease $release)
    {
        $data = $release->current();
        abort_unless($data && $data['version'] === $version, 404);
        return response()->file($release->package($version), ['Content-Type'=>'application/x-chrome-extension', 'X-Content-Type-Options'=>'nosniff', 'Cache-Control'=>'public, max-age=300']);
    }
}
