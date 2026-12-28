<?php

use Illuminate\Support\Facades\Route;
use Modules\Platform\Http\Controllers\MovedPageController;
use Modules\Publications\Http\Controllers\ManualPublicationsController;
use Modules\Publications\Http\Controllers\MyPublicationsController;
use Modules\Publications\Http\Controllers\ReportPublicationController;
use Modules\Publications\Http\Controllers\SuggestionsController;

// A tab of Edit profile.
Route::middleware(['auth', 'verified', 'account.active'])->prefix('/profile/publications')->name('publications.')->group(function () {
    Route::get('/', [MyPublicationsController::class, 'index'])->name('index');
    Route::get('/new', [ManualPublicationsController::class, 'create'])->name('manual');
    Route::get('/{claim}/edit', [ManualPublicationsController::class, 'edit'])->name('edit');
});

Route::middleware(['auth', 'verified', 'account.active'])->prefix('/publications')->name('publications.')->group(function () {
    // Old addresses.
    Route::get('/', MovedPageController::class)->defaults('to', '/app/profile/publications');
    Route::get('/manual', MovedPageController::class)->defaults('to', '/app/profile/publications/new');
    Route::get('/{claim}/edit', MovedPageController::class)->defaults('to', '/app/profile/publications/{claim}/edit');

    Route::get('/lookup', [MyPublicationsController::class, 'lookup'])->middleware('throttle:20,1')->name('lookup');
    Route::get('/suggestions', [SuggestionsController::class, 'index'])->middleware('throttle:20,1')->name('suggestions');
    Route::post('/suggestions/dismiss', [SuggestionsController::class, 'dismiss'])->middleware('throttle:120,1')->name('suggestions.dismiss');
    Route::post('/', [MyPublicationsController::class, 'store'])->middleware('throttle:60,60')->name('store');
    Route::post('/manual', [ManualPublicationsController::class, 'store'])->middleware('throttle:60,60')->name('manual.store');
    Route::put('/{claim}', [ManualPublicationsController::class, 'update'])->middleware('throttle:60,60')->name('update');
    Route::get('/{publication:short_id}/report', [ReportPublicationController::class, 'create'])->name('report');
    Route::post('/{publication:short_id}/report', [ReportPublicationController::class, 'store'])->middleware('throttle:10,60')->name('report.store');
    Route::delete('/{claim}', [MyPublicationsController::class, 'destroy'])->name('destroy');
});
