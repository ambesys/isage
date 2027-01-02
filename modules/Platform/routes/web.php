<?php

use Illuminate\Support\Facades\Route;
use Modules\Platform\Http\Controllers\BlogController;
use Modules\Platform\Http\Controllers\ContactController;
use Modules\Platform\Http\Controllers\CookieChoiceController;
use Modules\Platform\Http\Controllers\FeedbackController;
use Modules\Platform\Http\Controllers\HomeController;
use Modules\Platform\Http\Controllers\PageController;

Route::get('/', HomeController::class)->name('home');

Route::get('/join', [PageController::class, 'join'])->name('join');
Route::get('/join/organization', [PageController::class, 'joinOrganization'])->name('join.organization');

foreach (PageController::PAGES as $slug => $page) {
    Route::get('/'.$slug, [PageController::class, 'show'])->defaults('page', $slug)->name('pages.'.$slug);
}

Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/{slug}', [BlogController::class, 'show'])->name('blog.show');

Route::post('/cookie-choice', CookieChoiceController::class)->middleware('throttle:30,1')->name('cookie-choice');
// Someone who reloads or opens the address itself gets the page with the choice.
Route::get('/cookie-choice', fn () => redirect()->route('pages.cookies'));

Route::get('/contact', [ContactController::class, 'show'])->name('contact');
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:6,60')->name('contact.store');
Route::post('/feedback', FeedbackController::class)->middleware(['auth', 'verified', 'throttle:10,60'])->name('feedback');
