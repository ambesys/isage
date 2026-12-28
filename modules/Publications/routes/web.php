<?php

use Illuminate\Support\Facades\Route;
use Modules\Publications\Http\Controllers\PublicationPageController;
use Modules\Publications\Http\Controllers\ToolsController;

Route::get('/tools', [ToolsController::class, 'index'])->name('tools');
foreach (['h-index' => 'hIndex', 'citation' => 'citation'] as $tool => $action) {
    Route::match(['get', 'post'], "/tools/{$tool}", [ToolsController::class, $action])->middleware('throttle:40,1')->name("tools.{$tool}");
}

Route::get('/publication/{address}', PublicationPageController::class)
    ->where('address', '[a-z0-9-]+')
    ->name('publications.show');
