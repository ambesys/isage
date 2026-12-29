<?php

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Controllers\EmailChangeController;
use Modules\Identity\Http\Controllers\GoogleController;

Route::get('/login/google', [GoogleController::class, 'signIn'])->middleware(['guest', 'throttle:10,1'])->name('login.google');
// Also the way back when a member connects Google in the settings. One address, because each one must be registered at Google.
Route::get('/login/google/callback', [GoogleController::class, 'callback'])->middleware('throttle:10,1')->name('login.google.callback');

// Members without a password confirm with this that it is them.
Route::get('/user/confirm-password/google', [GoogleController::class, 'confirm'])->middleware(['auth', 'throttle:10,1'])->name('confirm.google');

// "This wasn't me", from the mail to the old address. Works without signing in: the other person may have changed the password.
Route::middleware(['signed', 'throttle:20,60'])->group(function () {
    Route::get('/account/email-change/{change}', [EmailChangeController::class, 'stop'])->name('email-change.stop');
    Route::post('/account/email-change/{change}', [EmailChangeController::class, 'undo'])->name('email-change.undo');
});
