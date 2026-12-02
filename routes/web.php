<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Ruvelo\Wiki\Http\Controllers\AccessController;
use Ruvelo\Wiki\Http\Controllers\AskController;
use Ruvelo\Wiki\Http\Controllers\HistoryController;
use Ruvelo\Wiki\Http\Controllers\PageController;
use Ruvelo\Wiki\Http\Controllers\SearchController;
use Ruvelo\Wiki\Http\Controllers\SpaceController;
use Ruvelo\Wiki\Http\Middleware\AuthorizeEditing;

// Special pages live under "/_/". Slugs can never contain "_", so they can
// never collide with a page.
Route::group([
    'prefix' => config('wiki.path', 'wiki'),
    'domain' => config('wiki.domain'),
    'middleware' => config('wiki.middleware', ['web']),
    'as' => 'wiki.',
], function () {
    Route::get('/', [PageController::class, 'home'])->name('home');
    Route::get('/_/pages', [PageController::class, 'index'])->name('index');
    Route::get('/_/recent', [HistoryController::class, 'recent'])->name('recent');
    Route::get('/_/search', SearchController::class)->name('search');

    Route::get('/_/spaces', [SpaceController::class, 'index'])->name('spaces.index');
    Route::post('/_/spaces', [SpaceController::class, 'store'])->name('spaces.store');
    Route::get('/_/spaces/{space}', [SpaceController::class, 'show'])->name('spaces.show');
    Route::get('/_/spaces/{space}/access', [AccessController::class, 'space'])->name('access.space');
    Route::put('/_/spaces/{space}/access', [AccessController::class, 'updateSpace'])->name('access.space.update');

    // "Ask the wiki". The page always exists; asking needs wiki.ai.api_key.
    Route::get('/_/ask', [AskController::class, 'form'])->name('ask');
    Route::post('/_/ask', [AskController::class, 'ask'])->name('ask.answer')->middleware(config('wiki.ai.middleware', []));

    Route::middleware([...config('wiki.edit_middleware', []), AuthorizeEditing::class])->group(function () {
        Route::get('/_/new', [PageController::class, 'create'])->name('create');
        Route::post('/_/new', [PageController::class, 'store'])->name('store');
        Route::post('/_/preview', [PageController::class, 'preview'])->name('preview');
        Route::get('/{page}/edit', [PageController::class, 'edit'])->name('edit');
        Route::put('/{page}', [PageController::class, 'update'])->name('update');
        Route::delete('/{page}', [PageController::class, 'destroy'])->name('destroy');
        Route::post('/{page}/history/{revision}/restore', [HistoryController::class, 'restore'])
            ->scopeBindings()->name('restore');
    });

    Route::get('/{page}/access', [AccessController::class, 'page'])->name('access.page');
    Route::put('/{page}/access', [AccessController::class, 'updatePage'])->name('access.page.update');

    Route::get('/{page}/history', [HistoryController::class, 'index'])->name('history');
    Route::get('/{page}/history/{revision}', [HistoryController::class, 'show'])
        ->scopeBindings()->name('revision');

    Route::get('/{slug}', [PageController::class, 'show'])->where('slug', '[^/]+')->name('show');
});
