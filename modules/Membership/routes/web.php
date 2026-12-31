<?php

use Illuminate\Support\Facades\Route;
use Modules\Membership\Http\Controllers\CertificateShareController;
use Modules\Membership\Http\Controllers\SupporterController;
use Modules\Membership\Http\Controllers\VerifyController;

Route::get('/supporters', [SupporterController::class, 'about'])->name('supporters');

Route::get('/verify', [VerifyController::class, 'form'])->middleware('throttle:verify')->name('verify.form');
Route::get('/verify/{id}', [VerifyController::class, 'show'])->middleware('throttle:verify')
    ->where('id', '[^/]{1,60}')->name('verify.show');

// Optional public share link for a certificate PDF (signed, 7 days).
Route::get('/certificates/{certificate:public_id}/shared', CertificateShareController::class)->middleware(['signed', 'throttle:30,1'])->name('certificates.shared');
