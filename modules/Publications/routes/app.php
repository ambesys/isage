<?php

use Illuminate\Support\Facades\Route;
use Modules\Publications\Http\Controllers\MyPublicationsController;

Route::middleware(['auth', 'verified', 'account.active'])->prefix('/publications')->name('publications.')->group(function () {
    Route::get('/', [MyPublicationsController::class, 'index'])->name('index');
    Route::get('/lookup', [MyPublicationsController::class, 'lookup'])->middleware('throttle:20,1')->name('lookup');
    Route::post('/', [MyPublicationsController::class, 'store'])->middleware('throttle:60,60')->name('store');
    Route::delete('/{claim}', [MyPublicationsController::class, 'destroy'])->name('destroy');
});
