<?php

use Illuminate\Support\Facades\Route;
use Modules\Platform\Http\Controllers\MovedPageController;
use Modules\Profiles\Http\Controllers\DashboardController;
use Modules\Profiles\Http\Controllers\MyProfileController;
use Modules\Profiles\Http\Controllers\NameChangeController;
use Modules\Profiles\Http\Controllers\OrcidController;
use Modules\Profiles\Http\Controllers\ProfileController;
use Modules\Profiles\Http\Controllers\ProfileItemController;
use Modules\Profiles\Http\Controllers\ProfilePanelController;
use Modules\Profiles\Http\Controllers\ProfileSetupController;
use Modules\Profiles\Http\Controllers\ResumeImportController;
use Modules\Profiles\Support\ProfileSections;
use Modules\Profiles\Support\ProfileSetup;

// Also the way back for people who are not signed in (OrcidController::signIn). One address, because each one must be registered at ORCID.
Route::get('/orcid/callback', [OrcidController::class, 'callback'])->middleware('throttle:10,1')->name('orcid.callback');

Route::middleware(['auth', 'verified', 'account.active'])->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');

    // Managed under Settings → Account. A connected iD opens the account, so the password comes first.
    Route::prefix('/orcid')->name('orcid.')->middleware('password.confirm')->group(function () {
        Route::post('/connect', [OrcidController::class, 'start'])->middleware('throttle:10,1')->name('connect');
        Route::delete('/', [OrcidController::class, 'destroy'])->name('disconnect');
    });

    Route::prefix('/profile')->name('profile.')->group(function () {
        // Members edit on their own profile page. Publications and Verification are in their own modules.
        Route::get('/edit/{section?}', MyProfileController::class)->whereIn('section', ProfileSections::panels())->name('edit');
        Route::get('/setup/{step?}', ProfileSetupController::class)->whereIn('step', array_keys(ProfileSetup::STEPS))->name('setup');
        Route::get('/import', [ResumeImportController::class, 'create'])->name('import');
        Route::post('/import', [ResumeImportController::class, 'read'])->middleware('throttle:10,60')->name('import.read');
        Route::post('/import/orcid', [ResumeImportController::class, 'readOrcid'])->middleware('throttle:10,60')->name('import.orcid');
        Route::post('/import/save', [ResumeImportController::class, 'store'])->middleware('throttle:20,60')->name('import.save');
        Route::get('/cities', [ProfileController::class, 'searchCities'])->middleware('throttle:120,1')->name('cities');
        // The form of one part, shown over the member's own profile page.
        Route::get('/panel/{section}', ProfilePanelController::class)->whereIn('section', ProfileSections::panels())->name('panel');

        // Old addresses.
        Route::get('/visibility', MovedPageController::class)->defaults('to', '/app/settings/privacy');
        Route::get('/', MovedPageController::class)->defaults('to', '/app/profile/edit');
        Route::get('/basics', MovedPageController::class)->defaults('to', '/app/profile/edit');
        Route::get('/linked-ids', MovedPageController::class)->defaults('to', ProfileSections::editUrl('links'));
        foreach (array_keys(ProfileSections::items()) as $old) {
            Route::get('/'.$old, MovedPageController::class)->defaults('to', ProfileSections::editUrl($old));
        }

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

        Route::whereIn('section', array_keys(ProfileSections::items()))->group(function () {
            Route::post('/{section}', [ProfileItemController::class, 'store'])->name('section.store');
            Route::put('/{section}/{ulid}', [ProfileItemController::class, 'update'])->name('section.update');
            Route::delete('/{section}/{ulid}', [ProfileItemController::class, 'destroy'])->name('section.destroy');
        });
    });
});
