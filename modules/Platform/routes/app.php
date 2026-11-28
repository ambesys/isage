<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
| Phase 0: a local-only UI kit page that proves the Inertia stack and shared
| branding props work. Real member-area routes (behind auth) arrive in Phase 1.
*/
if (app()->environment(['local', 'testing'])) {
    Route::get('/ui-kit', fn () => Inertia::render('Dev/UiKit'))->name('ui-kit');
}
