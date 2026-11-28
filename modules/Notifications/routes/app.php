<?php

use Illuminate\Support\Facades\Route;
use Modules\Notifications\Http\Controllers\NotificationsController;

// Reading notifications stays available to restricted accounts (read-only access).
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/notifications', [NotificationsController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationsController::class, 'readAll'])->name('notifications.read-all');
    Route::post('/notifications/{id}/read', [NotificationsController::class, 'read'])->whereUuid('id')->name('notifications.read');
    Route::get('/settings/notifications', [NotificationsController::class, 'preferences'])->name('settings.notifications');
    Route::put('/settings/notifications', [NotificationsController::class, 'updatePreferences'])->name('settings.notifications.update');
});
