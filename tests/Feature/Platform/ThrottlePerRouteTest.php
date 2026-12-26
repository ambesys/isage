<?php

use Illuminate\Support\Facades\Route;

it('counts each route on its own, per member', function () {
    Route::middleware(['web', 'auth', 'throttle:2,60'])->group(function () {
        Route::get('/_often', fn () => 'ok');
        Route::get('/_rare', fn () => 'ok');
    });
    $this->actingAs(member());
    $this->get('/_often')->assertOk();
    $this->get('/_often')->assertOk();
    $this->get('/_often')->assertTooManyRequests();
    $this->get('/_rare')->assertOk();
    $this->actingAs(member())->get('/_often')->assertOk();
});
