<?php

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Controllers\DataController;
use Modules\Identity\Http\Controllers\EmailChangeController;
use Modules\Identity\Http\Controllers\GoogleController;
use Modules\Identity\Http\Controllers\SettingsController;
use Modules\Platform\Http\Controllers\MovedPageController;

Route::middleware(['auth', 'verified', 'account.active'])->prefix('/settings')->name('settings.')->group(function () {
    Route::get('/', MovedPageController::class)->defaults('to', '/app/settings/privacy');
    Route::get('/account', [SettingsController::class, 'account'])->middleware('password.confirm')->name('account');
    Route::prefix('/account/email')->name('email.')->group(function () {
        Route::post('/', [EmailChangeController::class, 'store'])->middleware('throttle:5,60')->name('store');
        Route::delete('/', [EmailChangeController::class, 'destroy'])->name('destroy');
        Route::get('/{change}', [EmailChangeController::class, 'show'])->middleware(['signed', 'throttle:20,60'])->name('confirm');
        Route::post('/{change}', [EmailChangeController::class, 'confirm'])->middleware(['signed', 'throttle:20,60'])->name('confirm.store');
    });
    Route::get('/security', MovedPageController::class)->defaults('to', '/app/settings/account');
    Route::put('/password', [SettingsController::class, 'updatePassword'])->middleware('throttle:6,1')->name('password');
    Route::post('/google', [GoogleController::class, 'connect'])->middleware(['password.confirm', 'throttle:10,1'])->name('google.connect');
    Route::delete('/google', [GoogleController::class, 'destroy'])->middleware('password.confirm')->name('google.disconnect');
    // The page itself is in Networking, which knows the blocked members.
    Route::put('/privacy', [SettingsController::class, 'updatePrivacy'])->name('privacy.update');
});

// 900 seconds, see IdentityConfirmation::SECONDS.
Route::get('/settings/confirm/{page}', [SettingsController::class, 'confirmed'])->whereIn('page', ['account', 'data'])
    ->middleware(['auth', 'verified', 'password.confirm:password.confirm,900'])->name('settings.confirm');

// Your data: also open to restricted accounts and accounts awaiting deletion (they must be able to export and cancel).
Route::middleware(['auth', 'verified'])->prefix('/settings/data')->name('settings.data')->group(function () {
    Route::get('/', [DataController::class, 'show'])->name('');
    Route::post('/export', [DataController::class, 'requestExport'])->middleware('throttle:5,60')->name('.export');
    Route::get('/export/{export}', [DataController::class, 'download'])->middleware(['signed', 'throttle:20,60'])->name('.download');
    Route::post('/delete', [DataController::class, 'requestDeletion'])->middleware(['account.active', 'throttle:5,60'])->name('.delete');
    Route::post('/delete/cancel', [DataController::class, 'cancelDeletion'])->name('.delete.cancel');
});
