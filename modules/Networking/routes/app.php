<?php

use Illuminate\Support\Facades\Route;
use Modules\Networking\Http\Controllers\BlockController;
use Modules\Networking\Http\Controllers\FollowController;

Route::middleware(['auth', 'verified', 'account.active'])->prefix('/network')->name('network.')->group(function () {
    Route::get('/blocked', [BlockController::class, 'index'])->name('blocked');
    Route::get('/block/{username}', [BlockController::class, 'confirm'])->name('block');
    Route::post('/block/{username}', [BlockController::class, 'store'])->middleware('throttle:30,60')->name('block.store');
    Route::delete('/blocked/{ulid}', [BlockController::class, 'destroy'])->middleware('throttle:30,60')->name('unblock');

    Route::get('/following', [FollowController::class, 'index'])->name('following');
    Route::middleware('throttle:60,60')->prefix('/follow')->name('follow.')->group(function () {
        Route::post('/member/{username}', [FollowController::class, 'followMember'])->name('member');
        Route::delete('/member/{ulid}', [FollowController::class, 'unfollowMember'])->name('member.remove');
        Route::post('/organization/{slug}', [FollowController::class, 'followOrganization'])->name('organization');
        Route::delete('/organization/{ulid}', [FollowController::class, 'unfollowOrganization'])->name('organization.remove');
    });
});
