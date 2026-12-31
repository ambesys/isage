<?php

use Illuminate\Support\Facades\Route;
use Modules\Organizations\Http\Controllers\IdentifiersController;
use Modules\Organizations\Http\Controllers\InvitationsController;
use Modules\Organizations\Http\Controllers\MyOrganizationsController;
use Modules\Organizations\Http\Controllers\OrganizationLookupController;
use Modules\Organizations\Http\Controllers\PartnerOffersController;
use Modules\Organizations\Http\Controllers\RegistryLookupController;
use Modules\Organizations\Http\Controllers\WorkspaceController;
use Modules\Platform\Http\Controllers\MovedPageController;

// Restricted accounts can read the workspace and open the certificate, but change nothing.
Route::middleware(['auth', 'verified'])->prefix('/org/{organization}')->name('org.')->controller(WorkspaceController::class)->group(function () {
    Route::get('/', 'show')->name('show');
    Route::get('/edit', 'edit')->name('edit');
    Route::get('/representatives', 'representatives')->name('representatives');
    Route::get('/ror', 'ror')->name('ror');
    Route::get('/settings', 'settings')->name('settings');
});
Route::get('/org/{organization}/membership', MovedPageController::class)->middleware(['auth', 'verified'])->defaults('to', '/app/org/{organization}');

Route::middleware(['auth', 'verified', 'account.active'])->group(function () {
    Route::get('/lookup/organizations', OrganizationLookupController::class)->middleware('throttle:60,1')->name('lookup.organizations');
    Route::get('/lookup/journals', [RegistryLookupController::class, 'journal'])->middleware('throttle:60,1')->name('lookup.journals');
    Route::get('/lookup/companies', [RegistryLookupController::class, 'company'])->middleware('throttle:15,1')->name('lookup.companies');
    Route::get('/organizations', [MyOrganizationsController::class, 'index'])->name('organizations.index');
    Route::get('/organizations/propose', [MyOrganizationsController::class, 'create'])->name('organizations.create');
    Route::get('/organizations/claim', [MyOrganizationsController::class, 'claim'])->name('organizations.claim');
    Route::post('/organizations/claim', [MyOrganizationsController::class, 'storeClaim'])->middleware('throttle:10,60')->name('organizations.claim.store');
    Route::post('/organizations', [MyOrganizationsController::class, 'store'])->middleware('throttle:10,60')->name('organizations.store');

    Route::get('/invitations/{token}', [InvitationsController::class, 'show'])->where('token', '[A-Za-z0-9]{48}')->name('invitations.show');
    Route::post('/invitations/{token}/accept', [InvitationsController::class, 'accept'])->where('token', '[A-Za-z0-9]{48}')->name('invitations.accept');
    Route::post('/invitations/{token}/decline', [InvitationsController::class, 'decline'])->where('token', '[A-Za-z0-9]{48}')->name('invitations.decline');

    Route::prefix('/org/{organization}')->name('org.')->group(function () {
        Route::put('/', [WorkspaceController::class, 'update'])->name('update');
        Route::post('/ror-updates/{proposal}', [WorkspaceController::class, 'decideRorUpdate'])->name('ror-updates.decide');
        Route::post('/identifiers', [IdentifiersController::class, 'store'])->middleware('throttle:20,60')->name('identifiers.store');
        Route::delete('/identifiers/{identifier}', [IdentifiersController::class, 'destroy'])->name('identifiers.destroy');
        Route::get('/partner', [PartnerOffersController::class, 'show'])->name('partner');
        Route::post('/partner', [PartnerOffersController::class, 'store'])->middleware('throttle:10,60')->name('partner.store');
        Route::delete('/partner/{offer}', [PartnerOffersController::class, 'destroy'])->name('partner.destroy');
        Route::post('/logo', [WorkspaceController::class, 'uploadLogo'])->name('logo');
        Route::post('/departments', [WorkspaceController::class, 'storeDepartment'])->name('departments.store');
        Route::delete('/departments/{department}', [WorkspaceController::class, 'destroyDepartment'])->name('departments.destroy');
        Route::post('/representatives', [WorkspaceController::class, 'storeRepresentative'])->middleware('throttle:20,60')->name('representatives.store');
        Route::delete('/invitations/{invitation}', [WorkspaceController::class, 'revokeInvitation'])->name('invitations.destroy');
        Route::delete('/representatives/{member}', [WorkspaceController::class, 'destroyRepresentative'])->name('representatives.destroy');
    });
});
