<?php

use Illuminate\Support\Facades\Route;
use Modules\Admin\Http\Controllers\AuditController;
use Modules\Admin\Http\Controllers\DashboardController;
use Modules\Admin\Http\Controllers\MembersController;
use Modules\Admin\Http\Controllers\OrganizationsController;
use Modules\Admin\Http\Controllers\SettingsController;

// Prefix /admin, name admin.* — see Modules\Shared\ModuleServiceProvider.
Route::middleware(['auth', 'verified', 'staff'])->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::middleware('can:members.view')->group(function () {
        Route::get('/members', [MembersController::class, 'index'])->name('members.index');
        Route::get('/members/{user}', [MembersController::class, 'show'])->name('members.show');
        Route::put('/members/{user}/status', [MembersController::class, 'updateStatus'])->name('members.status');
        Route::put('/members/{user}/staff-roles', [MembersController::class, 'updateStaffRoles'])->name('members.staff-roles');
    });

    Route::middleware('can:organizations.manage')->group(function () {
        Route::get('/organizations', [OrganizationsController::class, 'index'])->name('organizations.index');
        Route::post('/organization-claims/{claim}/approve', [OrganizationsController::class, 'approve'])->name('claims.approve');
        Route::post('/organization-claims/{claim}/reject', [OrganizationsController::class, 'reject'])->name('claims.reject');
    });

    Route::get('/settings', [SettingsController::class, 'edit'])->middleware('can:settings.general')->name('settings.edit');
    Route::put('/settings', [SettingsController::class, 'update'])->middleware('can:settings.general')->name('settings.update');
    Route::post('/settings/assets', [SettingsController::class, 'uploadAsset'])->name('settings.assets');
    Route::delete('/settings/assets/{kind}', [SettingsController::class, 'removeAsset'])->name('settings.assets.destroy');

    Route::get('/audit', AuditController::class)->middleware('can:audit.view')->name('audit');
});
