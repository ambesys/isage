<?php

use Illuminate\Support\Facades\Route;
use Modules\Membership\Http\Controllers\MembershipController;
use Modules\Membership\Http\Controllers\PartnerDiscountController;
use Modules\Membership\Http\Controllers\SupporterController;
use Modules\Membership\Services\MembershipCard;
use Modules\Membership\Services\SharePrompts;

Route::middleware(['auth', 'verified'])->group(function () {
    // Viewing and downloading stay available to restricted accounts (read-only).
    Route::get('/membership', [MembershipController::class, 'show'])->name('membership.show');
    Route::get('/membership/certificates/{certificate}/download', [MembershipController::class, 'download'])->name('membership.certificates.download');

    Route::middleware('account.active')->group(function () {
        Route::get('/supporter', [SupporterController::class, 'show'])->name('supporter');
        Route::post('/supporter', [SupporterController::class, 'store'])->middleware('throttle:10,60')->name('supporter.store');
        Route::post('/supporter/code', [SupporterController::class, 'replaceCode'])->middleware('throttle:10,60')->name('supporter.code');
        Route::get('/org/{organization}/discount-codes', [PartnerDiscountController::class, 'show'])->name('org.discount-codes');
        Route::post('/org/{organization}/discount-codes', [PartnerDiscountController::class, 'check'])->middleware('throttle:60,1')->name('org.discount-codes.check');
        Route::post('/org/{organization}/discount-codes/key', [PartnerDiscountController::class, 'key'])->middleware('throttle:10,60')->name('org.discount-codes.key');
        Route::get('/membership/card/{format}', [MembershipController::class, 'card'])->whereIn('format', MembershipCard::FORMATS)->middleware('throttle:120,60')->name('membership.card');
        Route::put('/membership/{membership}', [MembershipController::class, 'update'])->middleware('throttle:20,60')->name('membership.update');
        Route::post('/membership/prompts', [MembershipController::class, 'prompt'])->middleware('throttle:30,60')->name('membership.prompts');
        Route::get('/membership/popup/{kind}', [MembershipController::class, 'popup'])->whereIn('kind', SharePrompts::KINDS)->name('membership.popup');
        Route::post('/membership/{membership}/prepare', [MembershipController::class, 'prepare'])->middleware('throttle:10,60')->name('membership.prepare');
        Route::post('/membership/{membership}/replace', [MembershipController::class, 'replace'])->middleware('throttle:10,60')->name('membership.replace');
        Route::post('/membership/certificates/{certificate}/share', [MembershipController::class, 'share'])->middleware('throttle:10,60')->name('membership.certificates.share');
    });
});
