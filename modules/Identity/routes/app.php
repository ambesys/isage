<?php

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Controllers\DataController;
use Modules\Identity\Http\Controllers\SettingsController;

Route::middleware(['auth', 'verified', 'account.active'])->prefix('/settings')->name('settings.')->group(function () {
    Route::get('/security', [SettingsController::class, 'security'])->middleware('password.confirm')->name('security');
    Route::put('/password', [SettingsController::class, 'updatePassword'])->middleware('throttle:6,1')->name('password');
    Route::get('/privacy', [SettingsController::class, 'privacy'])->name('privacy');
    Route::put('/privacy', [SettingsController::class, 'updatePrivacy'])->name('privacy.update');
});

// Your data: also open to restricted accounts and accounts awaiting deletion (they must be able to export and cancel).
Route::middleware(['auth', 'verified'])->prefix('/settings/data')->name('settings.data')->group(function () {
    Route::get('/', [DataController::class, 'show'])->name('');
    Route::post('/export', [DataController::class, 'requestExport'])->middleware('throttle:5,60')->name('.export');
    Route::get('/export/{export}', [DataController::class, 'download'])->middleware(['signed', 'throttle:20,60'])->name('.download');
    Route::post('/delete', [DataController::class, 'requestDeletion'])->middleware(['account.active', 'throttle:5,60'])->name('.delete');
    Route::post('/delete/cancel', [DataController::class, 'cancelDeletion'])->name('.delete.cancel');
});
