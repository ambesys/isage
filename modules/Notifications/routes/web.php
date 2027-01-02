<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;
use Modules\Notifications\Http\Controllers\NewsController;

Route::get('/news/{issue}', [NewsController::class, 'show'])->where('issue', '\d{4}-\d{2}')->name('news.show');

Route::middleware(['signed', 'throttle:30,1'])->whereUlid('user')->group(function () {
    Route::get('/news/stop/{user}', [NewsController::class, 'confirm'])->name('news.stop');
    // Mail programs post here directly, without a session. The signature protects it.
    Route::post('/news/stop/{user}', [NewsController::class, 'stop'])->withoutMiddleware(PreventRequestForgery::class)->name('news.stopped');
});
