<?php

use Illuminate\Support\Facades\Route;
use Modules\Membership\Http\Controllers\PartnerDiscountController;
use Modules\Membership\Http\Controllers\VerifyController;

Route::get('/v1/verify', [VerifyController::class, 'api'])->middleware('throttle:verify')->name('verify');
Route::post('/v1/partner-discount', [PartnerDiscountController::class, 'api'])->middleware('throttle:60,1')->name('partner-discount');
