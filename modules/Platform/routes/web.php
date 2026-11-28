<?php

use Illuminate\Support\Facades\Route;
use Modules\Platform\Http\Controllers\ContactController;
use Modules\Platform\Http\Controllers\HomeController;
use Modules\Platform\Http\Controllers\PageController;

Route::get('/', HomeController::class)->name('home');

Route::get('/join', [PageController::class, 'join'])->name('join');
Route::get('/join/organization', [PageController::class, 'joinOrganization'])->name('join.organization');

foreach (PageController::PAGES as $slug => $page) {
    Route::get('/'.$slug, [PageController::class, 'show'])->defaults('page', $slug)->name('pages.'.$slug);
}

Route::get('/contact', [ContactController::class, 'show'])->name('contact');
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:3,60')->name('contact.store');
