<?php

declare(strict_types = 1);

use App\Services\Docs\DocsRegistry;
use Inertia\Testing\AssertableInertia as Assert;

test('the docs root redirects to the first system page', function (): void {
    $first = app(DocsRegistry::class)->find('system')->pages()->first();

    $this->get('/docs')->assertRedirect(route('docs.system.show', $first->slug));
    expect(route('docs.system.index'))->toBe(url('docs'));
});

test('a system page exposes both collections to the header switcher', function (): void {
    $this->get(route('docs.system.show', 'introduction'))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('docs/show')
            ->where('collection.key', 'system')
            ->where('collection.title', 'Documentation')
            ->where('collection.url', url('docs'))
            ->where('collections.0.key', 'system')
            ->where('collections.1.key', 'api')
            ->where('page.markdownUrl', url('docs/introduction.md')));
});

test('system and api navigation never leak into each other', function (): void {
    $urls = function (string $route): array {
        $props = $this->get(route($route, 'introduction'))->viewData('page')['props'];

        return collect($props['navigation'])->pluck('pages')->flatten(1)->pluck('url')
            ->merge([$props['previous']['url'] ?? null, $props['next']['url'] ?? null])
            ->filter()->all();
    };

    $system = $urls('docs.system.show');
    $api    = $urls('docs.api.show');

    expect($system)->not->toBeEmpty()
        ->and($api)->not->toBeEmpty()
        ->and(collect($system)->filter(fn(string $url): bool => str_starts_with($url, url('docs/api/'))))->toBeEmpty()
        ->and(collect($api)->reject(fn(string $url): bool => str_starts_with($url, url('docs/api/'))))->toBeEmpty();
});

test('every system page renders', function (string $slug): void {
    expect($slug)->not->toBe('api');

    $this->get(route('docs.system.show', $slug))->assertOk();
})->with(function (): array {
    $slugs = array_map(fn(string $file): string => basename($file, '.md'), glob(__DIR__ . '/../../../resources/docs/system/*/*.md') ?: []);

    return array_combine($slugs, array_map(fn(string $slug): array => [$slug], $slugs));
});

test('a system page is served as markdown', function (): void {
    $this->get('/docs/introduction.md')
        ->assertOk()
        ->assertSee('# Introduction', false)
        ->assertSee('Chronos');
});

test('llms.txt and the sitemap list both collections', function (): void {
    $registry = app(DocsRegistry::class);
    $llms     = $this->get('/llms.txt')->assertOk();
    $sitemap  = $this->get('/sitemap.xml')->assertOk();

    $llms->assertSee('## Documentation: Getting Started')->assertSee('## API Reference: ');

    foreach (['system', 'api'] as $key) {
        $collection = $registry->find($key);

        $llms->assertSee('- [' . $collection->title . '](' . $collection->url() . '): ' . $collection->description, false);

        $collection->pages()->each(function ($page) use ($collection, $llms, $sitemap): void {
            $llms->assertSee($collection->markdownUrl($page));
            $sitemap->assertSee($collection->pageUrl($page));
        });
    }
});
