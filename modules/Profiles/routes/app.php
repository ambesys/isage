<?php

use Illuminate\Support\Facades\Route;
use Modules\Profiles\Http\Controllers\DashboardController;
use Modules\Profiles\Http\Controllers\NameChangeController;
use Modules\Profiles\Http\Controllers\OrcidController;
use Modules\Profiles\Http\Controllers\ProfileController;
use Modules\Profiles\Http\Controllers\ProfileItemController;

// Also the way back for people who are not signed in (OrcidController::signIn). One address, because each one must be registered at ORCID.
Route::get('/orcid/callback', [OrcidController::class, 'callback'])->middleware('throttle:10,1')->name('orcid.callback');

Route::middleware(['auth', 'verified', 'account.active'])->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');

    // Managed under Settings → Security. A connected iD opens the account, so the password comes first.
    Route::prefix('/orcid')->name('orcid.')->middleware('password.confirm')->group(function () {
        Route::post('/connect', [OrcidController::class, 'start'])->middleware('throttle:10,1')->name('connect');
        Route::delete('/', [OrcidController::class, 'destroy'])->name('disconnect');
    });

    Route::prefix('/profile')->name('profile.')->group(function () {
        Route::get('/', [ProfileController::class, 'edit'])->name('edit');
        Route::get('/preview', [ProfileController::class, 'preview'])->name('preview');
        Route::put('/basics', [ProfileController::class, 'updateBasics'])->name('basics');
        Route::post('/name-change', [NameChangeController::class, 'store'])->middleware('throttle:5,1440')->name('name-change');
        Route::delete('/name-change', [NameChangeController::class, 'destroy'])->name('name-change.withdraw');
        Route::put('/username', [ProfileController::class, 'updateUsername'])->name('username');
        Route::put('/roles', [ProfileController::class, 'updateRoles'])->name('roles');
        Route::put('/subjects', [ProfileController::class, 'updateSubjects'])->name('subjects');
        Route::get('/subjects/search', [ProfileController::class, 'searchSubjects'])->middleware('throttle:120,1')->name('subjects.search');
        Route::put('/interests', [ProfileController::class, 'updateInterests'])->name('interests');
        Route::put('/visibility', [ProfileController::class, 'updateVisibility'])->name('visibility');
        Route::post('/photo', [ProfileController::class, 'uploadPhoto'])->middleware('throttle:20,60')->name('photo');
        Route::delete('/photo', [ProfileController::class, 'deletePhoto'])->name('photo.destroy');

        Route::get('/{section}', [ProfileItemController::class, 'index'])->name('section');
        Route::post('/{section}', [ProfileItemController::class, 'store'])->name('section.store');
        Route::put('/{section}/{ulid}', [ProfileItemController::class, 'update'])->name('section.update');
        Route::delete('/{section}/{ulid}', [ProfileItemController::class, 'destroy'])->name('section.destroy');
    });
});
