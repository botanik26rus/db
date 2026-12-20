<?php

namespace App\Http\Controllers;

use App\Services\Browser\ChromeExtension;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ChromeExtensionController extends Controller
{
    public function download(string $version, ChromeExtension $extension): BinaryFileResponse
    {
        abort_unless($extension->version() === $version, 404);
        try {
            $path = $extension->archive($version);
        } catch (RuntimeException) {
            abort(503, 'Архив расширения временно недоступен. Проверьте установку проекта и PHP ZIP.');
        }

        clearstatcache(true, $path);
        return response()->download($path, $extension->filename($version), [
            'Content-Type'=>'application/zip',
            'Cache-Control'=>'private, no-store',
            'X-Content-Type-Options'=>'nosniff',
        ])->deleteFileAfterSend(true);
    }
}
