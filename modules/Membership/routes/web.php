<?php

use Illuminate\Support\Facades\Route;
use Modules\Membership\Http\Controllers\CertificateShareController;
use Modules\Membership\Http\Controllers\VerifyController;

Route::get('/verify', [VerifyController::class, 'form'])->middleware('throttle:verify')->name('verify.form');
Route::get('/verify/{number}', [VerifyController::class, 'show'])->middleware('throttle:verify')
    ->where('number', '[A-Za-z0-9/\-]{1,60}')->name('verify.show');

// Optional public share link for a certificate PDF (signed, 7 days).
Route::get('/certificates/{certificate}/shared', CertificateShareController::class)->middleware(['signed', 'throttle:30,1'])->name('certificates.shared');
