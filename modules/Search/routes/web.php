<?php

use Illuminate\Support\Facades\Route;
use Modules\Search\Http\Controllers\OrganizationDirectoryController;
use Modules\Search\Http\Controllers\OrganizationPeopleController;
use Modules\Search\Http\Controllers\PeopleDirectoryController;

foreach (array_keys(PeopleDirectoryController::DIRECTORIES) as $directory) {
    Route::get('/'.$directory, PeopleDirectoryController::class)->defaults('directory', $directory)->middleware('throttle:directory')->name('directory.'.$directory);

    // One address per person (docs/PROJECT_OVERVIEW.md).
    Route::get('/'.$directory.'/{username}', [PeopleDirectoryController::class, 'profile'])->where('username', '[a-z0-9-]+');
}

foreach (array_keys(OrganizationDirectoryController::DIRECTORIES) as $directory) {
    Route::get('/'.$directory, OrganizationDirectoryController::class)->defaults('directory', $directory)->middleware('throttle:directory')->name('directory.'.$directory);
}

Route::get('/organization/{slug}/people', OrganizationPeopleController::class)->where('slug', '[a-z0-9-]+')->middleware('throttle:directory')->name('organizations.people');
