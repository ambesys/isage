<?php

use Illuminate\Support\Facades\Route;
use Modules\Membership\Http\Controllers\VerifyController;

Route::get('/v1/memberships/verify', [VerifyController::class, 'api'])->middleware('throttle:verify')->name('memberships.verify');
