<?php

declare(strict_types = 1);

use App\Services\Docs\DocsRegistry;
use Inertia\Testing\AssertableInertia as Assert;

test('a guest can read the introduction page', function (): void {
    $this->get(route('docs.api.show', 'introduction'))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('docs/show')
            ->where('collection.key', 'api')
            ->where('collection.title', 'API Reference')
            ->where('collection.url', url('docs/api'))
            ->where('collections.1.key', 'api')
            ->where('page.slug', 'introduction')
            ->where('page.title', 'Introduction')
            ->where('page.section', 'Getting Started')
            ->where('page.html', fn($html) => str_contains((string) $html, 'Chronos External API'))
            ->where('headings.0.id', 'base-url')
            ->where('navigation.0.section', 'Getting Started')
            ->where('navigation.0.pages.0.slug', 'introduction')
            ->where('navigation.0.pages.0.url', url('docs/api/introduction'))
            ->where('page.markdownUrl', url('docs/api/introduction.md'))
            ->where('previous', null));
});

test('the index redirects to the first page', function (): void {
    $first = app(DocsRegistry::class)->find('api')->pages()->first();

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
        ->assertSee('](' . url('/images/docs/external-api/light/01-integrations-api-access-card.png') . ')', false)
        ->assertDontSee('](/images/', false);
});

test('an unknown markdown page is a 404', function (): void {
    $this->get('/docs/api/does-not-exist.md')->assertNotFound();
});

test('llms.txt lists every page with its markdown url', function (): void {
    $response = $this->get('/llms.txt')->assertOk();

    $api = app(DocsRegistry::class)->find('api');

    $api->pages()->each(
        fn($page) => $response->assertSee($api->markdownUrl($page)),
    );
});

test('the sitemap lists every page', function (): void {
    config()->set('landing.enabled', true);

    $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

    $response->assertSee(route('welcome'));

    $api = app(DocsRegistry::class)->find('api');

    $api->pages()->each(
        fn($page) => $response->assertSee($api->pageUrl($page)),
    );
});

test('the sitemap leaves out the landing page when it is disabled', function (): void {
    config()->set('landing.enabled', false);

    $this->get('/sitemap.xml')->assertOk()->assertDontSee(route('welcome'));
});

test('robots.txt allows only the landing page and the docs', function (): void {
    $robots = file_get_contents(public_path('robots.txt'));

    expect($robots)
        ->toContain("User-agent: *\nAllow: /welcome\nAllow: /images/og-landing.png\nAllow: /docs/\nAllow: /llms.txt\nAllow: /sitemap.xml\nAllow: /images/docs/\nDisallow: /\n")
        ->toContain('User-agent: GPTBot')
        ->toContain('User-agent: ClaudeBot');
});
