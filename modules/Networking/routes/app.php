<?php

use Illuminate\Support\Facades\Route;
use Modules\Networking\Http\Controllers\BlockController;
use Modules\Networking\Http\Controllers\CollaborationController;
use Modules\Networking\Http\Controllers\CollaborationReplyController;
use Modules\Networking\Http\Controllers\ConnectionController;
use Modules\Networking\Http\Controllers\FollowController;
use Modules\Networking\Http\Controllers\PrivacySettingsController;
use Modules\Platform\Http\Controllers\MovedPageController;

Route::get('/settings/privacy', PrivacySettingsController::class)->middleware(['auth', 'verified', 'account.active'])->name('settings.privacy');

Route::middleware(['auth', 'verified', 'account.active'])->prefix('/network')->name('network.')->group(function () {
    Route::redirect('/', '/app/network/connections')->name('index');
    Route::get('/notifications', MovedPageController::class)->defaults('to', '/app/settings/notifications#network');
    Route::get('/blocked', MovedPageController::class)->defaults('to', '/app/settings/privacy#blocked');
    Route::get('/block/{username}', [BlockController::class, 'confirm'])->name('block');
    Route::post('/block/{username}', [BlockController::class, 'store'])->middleware('throttle:30,60')->name('block.store');
    Route::delete('/blocked/{ulid}', [BlockController::class, 'destroy'])->middleware('throttle:30,60')->name('unblock');

    Route::get('/connections', [ConnectionController::class, 'index'])->name('connections');
    Route::delete('/connections/{ulid}', [ConnectionController::class, 'destroy'])->middleware('throttle:60,60')->name('connections.remove');
    Route::get('/connect/{username}', [ConnectionController::class, 'create'])->name('connect');
    Route::post('/connect/{username}', [ConnectionController::class, 'store'])->middleware('throttle:30,1440')->name('connect.store');
    Route::post('/requests/{ulid}/accept', [ConnectionController::class, 'accept'])->middleware('throttle:60,60')->name('requests.accept');
    Route::post('/requests/{ulid}/decline', [ConnectionController::class, 'decline'])->middleware('throttle:60,60')->name('requests.decline');
    Route::delete('/requests/{ulid}', [ConnectionController::class, 'withdraw'])->middleware('throttle:60,60')->name('requests.withdraw');

    Route::prefix('/collaborations')->name('collaborations')->group(function () {
        Route::get('/', [CollaborationController::class, 'index']);
        Route::get('/new', [CollaborationController::class, 'create'])->name('.create');
        Route::get('/{ulid}/replies', [CollaborationReplyController::class, 'index'])->name('.replies');
        Route::get('/{ulid}/reply', [CollaborationReplyController::class, 'create'])->name('.reply');
        Route::post('/{ulid}/reply', [CollaborationReplyController::class, 'store'])->middleware('throttle:10,1440')->name('.reply.store');
        Route::middleware('throttle:60,60')->group(function () {
            Route::post('/replies/{ulid}/accept', [CollaborationReplyController::class, 'accept'])->name('.replies.accept');
            Route::post('/replies/{ulid}/decline', [CollaborationReplyController::class, 'decline'])->name('.replies.decline');
            Route::delete('/replies/{ulid}', [CollaborationReplyController::class, 'destroy'])->name('.replies.withdraw');
        });
        Route::get('/{ulid}/edit', [CollaborationController::class, 'edit'])->name('.edit');
        Route::middleware('throttle:20,1440')->group(function () {
            Route::post('/', [CollaborationController::class, 'store'])->name('.store');
            Route::put('/{ulid}', [CollaborationController::class, 'update'])->name('.update');
            Route::post('/{ulid}/close', [CollaborationController::class, 'close'])->name('.close');
            Route::post('/{ulid}/reopen', [CollaborationController::class, 'reopen'])->name('.reopen');
            Route::delete('/{ulid}', [CollaborationController::class, 'destroy'])->name('.destroy');
        });
    });

    Route::get('/following', [FollowController::class, 'index'])->name('following');
    Route::middleware('throttle:60,60')->prefix('/follow')->name('follow.')->group(function () {
        Route::post('/member/{username}', [FollowController::class, 'followMember'])->name('member');
        Route::delete('/member/{ulid}', [FollowController::class, 'unfollowMember'])->name('member.remove');
        Route::post('/organization/{slug}', [FollowController::class, 'followOrganization'])->name('organization');
        Route::delete('/organization/{ulid}', [FollowController::class, 'unfollowOrganization'])->name('organization.remove');
    });
});
