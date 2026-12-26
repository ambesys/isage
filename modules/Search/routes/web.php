<?php

use Illuminate\Support\Facades\Route;
use Modules\Search\Http\Controllers\PeopleDirectoryController;

foreach (array_keys(PeopleDirectoryController::DIRECTORIES) as $directory) {
    Route::get('/'.$directory, PeopleDirectoryController::class)->defaults('directory', $directory)->middleware('throttle:directory')->name('directory.'.$directory);

    // One address per person (docs/PROJECT_OVERVIEW.md).
    Route::get('/'.$directory.'/{username}', [PeopleDirectoryController::class, 'profile'])->where('username', '[a-z0-9-]+');
}
