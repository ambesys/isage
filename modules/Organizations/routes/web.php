<?php

use Illuminate\Support\Facades\Route;
use Modules\Organizations\Http\Controllers\OrganizationPageController;

Route::get('/organization/{slug}', [OrganizationPageController::class, 'show'])
    ->where('slug', '[a-z0-9-]+')
    ->name('organizations.show');
