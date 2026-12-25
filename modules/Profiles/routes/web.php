<?php

use Illuminate\Support\Facades\Route;
use Modules\Profiles\Http\Controllers\ProfilePageController;

Route::get('/profile/{username}', [ProfilePageController::class, 'show'])
    ->where('username', '[a-z0-9-]+')
    ->name('profiles.show');
