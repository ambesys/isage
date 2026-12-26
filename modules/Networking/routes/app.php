<?php

use Illuminate\Support\Facades\Route;
use Modules\Networking\Http\Controllers\BlockController;

Route::middleware(['auth', 'verified', 'account.active'])->prefix('/network')->name('network.')->group(function () {
    Route::get('/blocked', [BlockController::class, 'index'])->name('blocked');
    Route::get('/block/{username}', [BlockController::class, 'confirm'])->name('block');
    Route::post('/block/{username}', [BlockController::class, 'store'])->middleware('throttle:30,60')->name('block.store');
    Route::delete('/blocked/{ulid}', [BlockController::class, 'destroy'])->middleware('throttle:30,60')->name('unblock');
});
