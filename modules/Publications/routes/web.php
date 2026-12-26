<?php

use Illuminate\Support\Facades\Route;
use Modules\Publications\Http\Controllers\PublicationPageController;

Route::get('/publication/{address}', PublicationPageController::class)
    ->where('address', '[a-z0-9-]+')
    ->name('publications.show');
