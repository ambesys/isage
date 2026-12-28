<?php

use Illuminate\Support\Facades\Route;
use Modules\Platform\Http\Controllers\MovedPageController;
use Modules\Verification\Http\Controllers\OrganizationAffiliationsController;
use Modules\Verification\Http\Controllers\VerificationController;

Route::middleware(['auth', 'verified'])->group(function () {
    // A tab of Edit profile. Also open to restricted accounts, except for new requests.
    Route::get('/profile/verification', [VerificationController::class, 'index'])->name('verification.index');
    Route::get('/profile/verification/new', [VerificationController::class, 'create'])->middleware('account.active')->name('verification.create');
    Route::get('/profile/verification/{verification}', [VerificationController::class, 'show'])->name('verification.show');

    // Old addresses.
    Route::get('/verification', MovedPageController::class)->defaults('to', '/app/profile/verification');
    Route::get('/verification/new', MovedPageController::class)->defaults('to', '/app/profile/verification/new');
    Route::get('/verification/{verification}', MovedPageController::class)->defaults('to', '/app/profile/verification/{verification}');

    Route::middleware('account.active')->group(function () {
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
});
