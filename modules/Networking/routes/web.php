<?php

use Illuminate\Support\Facades\Route;
use Modules\Networking\Http\Controllers\CollaborationDirectoryController;

Route::middleware(['directory.open', 'throttle:60,1'])->group(function () {
    Route::get('/collaborations', [CollaborationDirectoryController::class, 'index'])->name('collaborations.index');
    Route::get('/collaborations/{ulid}', [CollaborationDirectoryController::class, 'show'])->where('ulid', '[0-9A-Za-z]{26}')->name('collaborations.show');
});
