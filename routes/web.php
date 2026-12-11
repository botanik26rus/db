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
