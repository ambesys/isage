<?php

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Controllers\GoogleController;

Route::get('/login/google', [GoogleController::class, 'signIn'])->middleware(['guest', 'throttle:10,1'])->name('login.google');
// Also the way back when a member connects Google in the settings. One address, because each one must be registered at Google.
Route::get('/login/google/callback', [GoogleController::class, 'callback'])->middleware('throttle:10,1')->name('login.google.callback');
