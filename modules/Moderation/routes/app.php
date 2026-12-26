<?php

use Illuminate\Support\Facades\Route;
use Modules\Moderation\Http\Controllers\DecisionsController;
use Modules\Moderation\Http\Controllers\ReportController;

Route::middleware(['auth', 'verified', 'account.active'])->group(function () {
    Route::get('/report/{username}', [ReportController::class, 'create'])->name('report');
    Route::post('/report/{username}', [ReportController::class, 'store'])->middleware('throttle:10,1440')->name('report.store');
    Route::get('/decisions', [DecisionsController::class, 'index'])->name('decisions');
    // Also open to suspended members, see EnsureAccountActive.
    Route::post('/decisions/{case}/appeal', [DecisionsController::class, 'appeal'])->middleware('throttle:10,60')->name('decisions.appeal');
});
