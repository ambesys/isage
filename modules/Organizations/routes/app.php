<?php

use Illuminate\Support\Facades\Route;
use Modules\Organizations\Http\Controllers\MyOrganizationsController;
use Modules\Organizations\Http\Controllers\OrganizationLookupController;
use Modules\Organizations\Http\Controllers\WorkspaceController;

Route::middleware(['auth', 'verified', 'account.active'])->group(function () {
    Route::get('/lookup/organizations', OrganizationLookupController::class)->middleware('throttle:60,1')->name('lookup.organizations');
    Route::get('/organizations', [MyOrganizationsController::class, 'index'])->name('organizations.index');
    Route::get('/organizations/propose', [MyOrganizationsController::class, 'create'])->name('organizations.create');
    Route::post('/organizations', [MyOrganizationsController::class, 'store'])->middleware('throttle:10,60')->name('organizations.store');

    Route::prefix('/org/{organization}')->name('org.')->group(function () {
        Route::get('/', [WorkspaceController::class, 'show'])->name('show');
        Route::put('/', [WorkspaceController::class, 'update'])->name('update');
        Route::post('/logo', [WorkspaceController::class, 'uploadLogo'])->name('logo');
        Route::post('/departments', [WorkspaceController::class, 'storeDepartment'])->name('departments.store');
        Route::delete('/departments/{department}', [WorkspaceController::class, 'destroyDepartment'])->name('departments.destroy');
        Route::post('/representatives', [WorkspaceController::class, 'storeRepresentative'])->name('representatives.store');
        Route::delete('/representatives/{member}', [WorkspaceController::class, 'destroyRepresentative'])->name('representatives.destroy');
    });
});
