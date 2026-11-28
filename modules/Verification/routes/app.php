<?php

use Illuminate\Support\Facades\Route;
use Modules\Verification\Http\Controllers\OrganizationAffiliationsController;
use Modules\Verification\Http\Controllers\VerificationController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/verification', [VerificationController::class, 'index'])->name('verification.index');

    Route::middleware('account.active')->group(function () {
        Route::get('/verification/new', [VerificationController::class, 'create'])->name('verification.create');
        Route::post('/verification', [VerificationController::class, 'store'])->middleware('throttle:10,60')->name('verification.store');
        Route::post('/verification/work-email', [VerificationController::class, 'startWorkEmail'])->middleware('throttle:5,60')->name('verification.work-email');
        Route::post('/verification/organization-confirmation', [VerificationController::class, 'requestConfirmation'])->middleware('throttle:10,60')->name('verification.org-confirmation');
        Route::post('/verification/claims/{claim}/code', [VerificationController::class, 'confirmCode'])->middleware('throttle:10,10')->name('verification.code');
        Route::post('/verification/{verification}/evidence', [VerificationController::class, 'respond'])->middleware('throttle:20,60')->name('verification.respond');
        Route::post('/verification/{verification}/work-email', [VerificationController::class, 'startOrganizationWorkEmail'])->middleware('throttle:5,60')->name('verification.org-work-email');
        Route::post('/verification/{verification}/withdraw', [VerificationController::class, 'withdraw'])->name('verification.withdraw');

        Route::get('/org/{organization}/affiliations', [OrganizationAffiliationsController::class, 'index'])->name('org.affiliations');
        Route::post('/org/{organization}/affiliations/{claim}/confirm', [OrganizationAffiliationsController::class, 'confirm'])->name('org.affiliations.confirm');
        Route::post('/org/{organization}/affiliations/{claim}/decline', [OrganizationAffiliationsController::class, 'decline'])->name('org.affiliations.decline');
    });

    Route::get('/verification/{verification}', [VerificationController::class, 'show'])->name('verification.show');
});
