<?php

use Illuminate\Support\Facades\Route;
use Modules\Profiles\Http\Controllers\OrcidController;
use Modules\Profiles\Http\Controllers\ProfilePageController;

Route::get('/login/orcid', [OrcidController::class, 'signIn'])->middleware(['guest', 'throttle:10,1'])->name('login.orcid');
// Members without a password confirm with this that it is them.
Route::get('/user/confirm-password/orcid', [OrcidController::class, 'confirm'])->middleware(['auth', 'throttle:10,1'])->name('confirm.orcid');

Route::get('/profile/{username}', [ProfilePageController::class, 'show'])
    ->where('username', '[a-z0-9-]+')
    ->name('profiles.show');
