<?php

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Controllers\SettingsController;

Route::middleware(['auth', 'verified', 'account.active'])->prefix('/settings')->name('settings.')->group(function () {
    Route::get('/security', [SettingsController::class, 'security'])->middleware('password.confirm')->name('security');
    Route::put('/password', [SettingsController::class, 'updatePassword'])->middleware('throttle:6,1')->name('password');
    Route::get('/privacy', [SettingsController::class, 'privacy'])->name('privacy');
    Route::put('/privacy', [SettingsController::class, 'updatePrivacy'])->name('privacy.update');
});
