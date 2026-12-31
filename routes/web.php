<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Standard POST routes: secrets never enter Livewire public state, URLs or flash input.
Route::middleware(['auth', 'throttle:5,1'])->prefix('admin/personal-backup')->group(function () {
    Route::post('/download', [\App\Http\Controllers\PersonalBackupController::class, 'download'])->name('personal-backup.download');
    Route::post('/restore', [\App\Http\Controllers\PersonalBackupController::class, 'restore'])->name('personal-backup.restore');
});

Route::middleware(['auth','throttle:20,1'])->prefix('oauth/vk')->group(function () {
    Route::get('/choose', [\App\Http\Controllers\VkOAuthController::class,'choose'])->name('vk.oauth.choose');
    Route::post('/start', [\App\Http\Controllers\VkOAuthController::class,'start'])->name('vk.oauth.start');
    Route::get('/callback', [\App\Http\Controllers\VkOAuthController::class,'callback'])->name('vk.oauth.callback');
    Route::post('/callback', [\App\Http\Controllers\VkOAuthController::class,'legacy'])->name('vk.oauth.legacy');
});

Route::middleware(['auth', \Illuminate\Session\Middleware\AuthenticateSession::class, 'throttle:20,1'])->prefix('oauth/ok')->group(function () {
    Route::get('/choose', [\App\Http\Controllers\OkOAuthController::class,'choose'])->name('ok.oauth.choose');
    Route::post('/start', [\App\Http\Controllers\OkOAuthController::class,'start'])->name('ok.oauth.start');
    Route::get('/callback', [\App\Http\Controllers\OkOAuthController::class,'callback'])->name('ok.oauth.callback');
});

// Browser extension uses the current web session, never a stored panel password.
Route::middleware(['auth', \Illuminate\Session\Middleware\AuthenticateSession::class, 'throttle:120,1'])
    ->prefix('admin/browser-access-api')->group(function () {
        Route::get('/session', [\App\Http\Controllers\BrowserAccessController::class,'session']);
        Route::post('/counts', [\App\Http\Controllers\BrowserAccessController::class,'counts']);
        Route::post('/matches', [\App\Http\Controllers\BrowserAccessController::class,'matches']);
        Route::post('/reveal', [\App\Http\Controllers\BrowserAccessController::class,'reveal'])->middleware('throttle:30,1');
    });

// Version is read from the canonical Chrome manifest, not from a stored ZIP.
Route::get('/admin/chrome-extension/{version}/download', [\App\Http\Controllers\ChromeExtensionController::class, 'download'])
    ->middleware(['auth', \Illuminate\Session\Middleware\AuthenticateSession::class, 'throttle:10,1'])
    ->where('version', '[0-9]+(?:\.[0-9]+){1,3}')
    ->name('chrome-extension.download');

// Public distribution contains only signed extension code, never account data.
Route::get('/chrome-updates/update.xml', [\App\Http\Controllers\ChromeUpdateController::class, 'manifest'])->middleware('throttle:120,1');
Route::get('/chrome-updates/{version}.crx', [\App\Http\Controllers\ChromeUpdateController::class, 'download'])->where('version', '[0-9]+(?:\.[0-9]+){1,3}')->middleware('throttle:120,1');

// User MTProto authentication: never place codes, passwords or session strings in URLs/Livewire state.
Route::middleware(['auth', \Illuminate\Session\Middleware\AuthenticateSession::class, 'throttle:30,1'])
    ->prefix('admin/telegram-api')->group(function () {
        Route::get('/settings',[\App\Http\Controllers\TelegramSessionController::class,'settings'])->name('telegram.settings');
        Route::post('/settings',[\App\Http\Controllers\TelegramSessionController::class,'saveSettings'])->name('telegram.settings.save');
        Route::get('/accounts/{account}',[\App\Http\Controllers\TelegramSessionController::class,'show'])->whereNumber('account')->name('telegram.session.show');
        Route::post('/accounts/{account}',[\App\Http\Controllers\TelegramSessionController::class,'operate'])->whereNumber('account')->name('telegram.session.operate');
    });
