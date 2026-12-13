<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

\Illuminate\Support\Facades\Schedule::command('vk:monitor-dispatch')->everyMinute()->withoutOverlapping(2)->onOneServer();

\Illuminate\Support\Facades\Schedule::command('vk:friends-dispatch')->everyMinute()->withoutOverlapping(2)->onOneServer();
