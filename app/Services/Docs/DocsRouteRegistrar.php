<?php

declare(strict_types = 1);

namespace App\Services\Docs;

use App\Http\Controllers\Docs\DocsIndexController;
use App\Http\Controllers\Docs\DocsMarkdownController;
use App\Http\Controllers\Docs\DocsPageController;
use App\Http\Controllers\Docs\DocsSearchIndexController;
use Illuminate\Support\Facades\Route;

/**
 * Registers the index, search index, markdown and page routes of every collection in `config/docs.php`.
 *
 * Collections can nest (`docs` and `docs/api`), so the deepest paths are registered first: that way
 * `/docs/api` reaches the API collection instead of a page called `api` in the outer one.
 */
class DocsRouteRegistrar
{
    private const string SLUG = '[a-z0-9-]+';

    public static function register(DocsRegistry $registry): void
    {
        $collections = $registry->collections()
            ->sortByDesc(fn(DocsCollection $collection): int => substr_count($collection->path, '/'));

        foreach ($collections as $collection) {
            Route::prefix($collection->path)->as("docs.{$collection->key}.")->group(function () use ($collection): void {
                Route::get('/', DocsIndexController::class)->defaults('collection', $collection->key)->name('index');
                Route::get('search-index.json', DocsSearchIndexController::class)->defaults('collection', $collection->key)->name('search-index');
                Route::get('{page}.md', DocsMarkdownController::class)->where('page', self::SLUG)->defaults('collection', $collection->key)->name('markdown');
                Route::get('{page}', DocsPageController::class)->where('page', self::SLUG)->defaults('collection', $collection->key)->name('show');
            });
        }
    }
}
