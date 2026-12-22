<?php

namespace App\Console\Commands;

use App\Services\Browser\ChromeExtension;
use App\Services\Browser\ChromeRelease;
use Illuminate\Console\Command;

class PublishChromeExtension extends Command
{
    protected $signature = 'chrome:publish';
    protected $description = 'Publish the current signed Chrome extension release';

    public function handle(ChromeRelease $release, ChromeExtension $extension): int
    {
        try {
            $data = $release->publish($extension, (string) config('app.url'));
            $this->info('Published '.$data['version'].' ('.$data['id'].')');
            return self::SUCCESS;
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }
    }
}
