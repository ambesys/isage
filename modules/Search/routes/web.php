<?php

use Illuminate\Support\Facades\Route;
use Modules\Platform\Http\Controllers\MovedPageController;
use Modules\Search\Http\Controllers\CrawlerFilesController;
use Modules\Search\Http\Controllers\ExpertFinderController;
use Modules\Search\Http\Controllers\OrganizationDirectoryController;
use Modules\Search\Http\Controllers\OrganizationPeopleController;
use Modules\Search\Http\Controllers\PeopleDirectoryController;
use Modules\Search\Http\Controllers\PublicationDirectoryController;
use Modules\Search\Http\Controllers\SearchController;
use Modules\Search\Http\Controllers\TopicController;

foreach (array_keys(PeopleDirectoryController::DIRECTORIES) as $directory) {
    Route::get('/'.$directory, PeopleDirectoryController::class)->defaults('directory', $directory)->middleware(['directory.open', 'throttle:directory'])->name('directory.'.$directory);

    // One address per person (docs/PROJECT_OVERVIEW.md).
    Route::get('/'.$directory.'/{username}', [PeopleDirectoryController::class, 'profile'])->where('username', '[a-z0-9-]+');
}

foreach (array_keys(OrganizationDirectoryController::DIRECTORIES) as $directory) {
    Route::get('/'.$directory, OrganizationDirectoryController::class)->defaults('directory', $directory)->middleware(['directory.open', 'throttle:directory'])->name('directory.'.$directory);
}

Route::get('/institutions', MovedPageController::class)->defaults('to', '/organizations'); // its address until January 2027

Route::get('/organization/{slug}/people', OrganizationPeopleController::class)->where('slug', '[a-z0-9-]+')->middleware('throttle:directory')->name('organizations.people');

Route::get('/publications', PublicationDirectoryController::class)->middleware(['directory.open', 'throttle:directory'])->name('directory.publications');
Route::get('/topics', [TopicController::class, 'index'])->middleware(['directory.open', 'throttle:directory'])->name('topics.index');
Route::get('/topics/{slug}', [TopicController::class, 'show'])->where('slug', '[a-z0-9-]+')->middleware(['directory.open', 'throttle:directory'])->name('topics.show');

Route::get('/search', SearchController::class)->middleware('throttle:directory')->name('search');

// Members only: they agreed to be found by other members, not by everybody.
Route::get('/experts', ExpertFinderController::class)->middleware(['directory.open', 'auth', 'verified', 'account.active', 'throttle:directory'])->name('experts');

Route::get('/robots.txt', [CrawlerFilesController::class, 'robots'])->name('robots');
Route::get('/sitemap.xml', [CrawlerFilesController::class, 'sitemap'])->name('sitemaps.index');
Route::get('/sitemaps/{name}.xml', [CrawlerFilesController::class, 'sitemap'])->where('name', '[a-z]+-[0-9]+')->name('sitemaps.show');
