<?php

declare(strict_types = 1);

use App\Services\Docs\DocsRegistry;
use App\Services\Docs\DocsRouteRegistrar;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->root = sys_get_temp_dir() . '/docs-routing-' . uniqid();

    $write = function (string $path, string $title, string $section): void {
        File::ensureDirectoryExists(dirname("{$this->root}/{$path}"));
        File::put("{$this->root}/{$path}", "---\ntitle: {$title}\nsection: {$section}\norder: 1\n---\n\n## {$title} body\n");
    };

    $write('system/01-setup/getting-started.md', 'Getting started', 'Setup');
    $write('system/01-setup/guides.md', 'Shadowed page', 'Setup');
    $write('guides/01-usage/examples.md', 'Examples', 'Usage');

    $registry = new DocsRegistry([
        'system' => ['title' => 'System', 'path' => 'docs', 'description' => 'Set up and operate the system.', 'directory' => "{$this->root}/system"],
        'guides' => ['title' => 'Guides', 'path' => 'docs/guides', 'directory' => "{$this->root}/guides"],
    ]);

    $routes = new RouteCollection();

    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (!str_starts_with((string) $route->getName(), 'docs.')) {
            $routes->add($route);
        }
    }

    Route::setRoutes($routes);

    app()->instance(DocsRegistry::class, $registry);
    DocsRouteRegistrar::register($registry);
    Route::getRoutes()->refreshNameLookups();
});

afterEach(function (): void {
    File::deleteDirectory($this->root);
});

test('a collection can be served at the root of the docs path', function (): void {
    $this->get('/docs')->assertRedirect(url('docs/getting-started'));

    $this->get('/docs/getting-started')
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('docs/show')
            ->where('collection.key', 'system')
            ->where('collection.url', url('docs'))
            ->where('page.markdownUrl', url('docs/getting-started.md'))
            ->where('navigation.0.pages.0.url', url('docs/getting-started'))
            ->where('collections.1.key', 'guides'));

    $this->get('/docs/getting-started.md')
        ->assertOk()
        ->assertSee('Getting started body');
});

test('a nested collection wins over a page with the same slug in the outer one', function (): void {
    $this->get('/docs/guides')->assertRedirect(url('docs/guides/examples'));

    $this->get('/docs/guides/examples')
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('collection.key', 'guides')->where('page.slug', 'examples'));

    $routes = collect(Route::getRoutes()->getRoutes())->map(fn($route): ?string => $route->getName())->values();

    expect($routes->search('docs.guides.show'))->toBeLessThan($routes->search('docs.system.show'));
});

test('an unknown page in either collection is a 404', function (): void {
    $this->get('/docs/does-not-exist')->assertNotFound();
    $this->get('/docs/guides/does-not-exist')->assertNotFound();
});

test('llms.txt and the sitemap list every collection', function (): void {
    $this->get('/llms.txt')
        ->assertOk()
        ->assertSee('- [System](' . url('docs') . '): Set up and operate the system.', false)
        ->assertSee('- [Guides](' . url('docs/guides') . ')', false)
        ->assertSee('## System: Setup')
        ->assertSee('## Guides: Usage')
        ->assertSee(url('docs/getting-started.md'))
        ->assertSee(url('docs/guides/examples.md'));

    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertSee(url('docs/getting-started'))
        ->assertSee(url('docs/guides/examples'));
});

test('each collection serves a search index with one entry per page part', function (): void {
    $this->get('/docs/search-index.json')
        ->assertOk()
        ->assertJsonCount(2)
        ->assertJsonPath('0.id', 'getting-started#getting-started-body')
        ->assertJsonPath('0.page', 'Getting started')
        ->assertJsonPath('0.heading', 'Getting started body')
        ->assertJsonPath('0.url', url('docs/getting-started#getting-started-body'));

    $this->get('/docs/guides/search-index.json')
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.page', 'Examples');
});
