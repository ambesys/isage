<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;
use Modules\Leads\Http\Controllers\InvitationController;

Route::middleware(['signed', 'throttle:30,1'])->prefix('/invitation/{lead}')->name('invitation.')->whereUlid('lead')->group(function () {
    Route::get('/', [InvitationController::class, 'open'])->name('open');
    Route::get('/stop/{code}', [InvitationController::class, 'confirm'])->where('code', '[0-9a-f]{64}')->name('stop');
    // Mail programs post here directly, without a session. The signature protects it.
    Route::post('/stop/{code}', [InvitationController::class, 'stop'])->where('code', '[0-9a-f]{64}')->withoutMiddleware(PreventRequestForgery::class)->name('stopped');
});
