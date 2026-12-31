<?php

use Illuminate\Support\Facades\Route;
use Modules\Organizations\Http\Controllers\OrganizationPageController;
use Modules\Organizations\Http\Controllers\PartnerOffersController;

Route::get('/partners', [PartnerOffersController::class, 'index'])->name('partners');
Route::get('/organization/{slug}', [OrganizationPageController::class, 'show'])
    ->where('slug', '[a-z0-9-]+')
    ->name('organizations.show');
