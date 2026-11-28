<?php

declare(strict_types = 1);

use App\Services\ApiDocs\ApiDocumentation;
use Inertia\Testing\AssertableInertia as Assert;

test('a guest can read the introduction page', function (): void {
    $this->get(route('docs.api.show', 'introduction'))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('docs/api/show')
            ->where('page.slug', 'introduction')
            ->where('page.title', 'Introduction')
            ->where('page.section', 'Getting Started')
            ->where('page.html', fn($html) => str_contains((string) $html, 'Chronos External API'))
            ->where('headings.0.id', 'base-url')
            ->where('navigation.0.section', 'Getting Started')
            ->where('navigation.0.pages.0.slug', 'introduction')
            ->where('previous', null));
});

test('the index redirects to the first page', function (): void {
    $first = app(ApiDocumentation::class)->pages()->first();

    $this->get(route('docs.api.index'))->assertRedirect(route('docs.api.show', $first->slug));
});

test('an unknown page is a 404', function (): void {
    $this->get('/docs/api/does-not-exist')->assertNotFound();
});

test('path traversal and non-page files are a 404', function (string $path): void {
    $this->get($path)->assertNotFound();
})->with([
    'encoded traversal' => '/docs/api/..%2F..%2F.env',
    'readme'            => '/docs/api/README',
    'readme lowercase'  => '/docs/api/readme',
    'dot segments'      => '/docs/api/../../.env',
    'nested path'       => '/docs/api/01-getting-started/introduction',
    'file extension'    => '/docs/api/introduction.txt',
]);

test('every discovered page renders', function (string $slug): void {
    $this->get(route('docs.api.show', $slug))->assertOk();
})->with(function (): array {
    $slugs = array_map(fn(string $file): string => basename($file, '.md'), glob(__DIR__ . '/../../../resources/docs/api/*/*.md') ?: []);

    return array_combine($slugs, array_map(fn(string $slug): array => [$slug], $slugs));
});

test('a page is served as plain markdown for AI models', function (): void {
    $this->get('/docs/api/introduction.md')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')
        ->assertSee('# Introduction', false)
        ->assertSee('Chronos External API');
});

test('markdown images use absolute urls', function (): void {
    $this->get('/docs/api/authentication.md')
        ->assertOk()
        ->assertSee('](' . url('/images/docs/external-api/01-integrations-api-access-card.png') . ')', false)
        ->assertDontSee('](/images/', false);
});

test('an unknown markdown page is a 404', function (): void {
    $this->get('/docs/api/does-not-exist.md')->assertNotFound();
});
