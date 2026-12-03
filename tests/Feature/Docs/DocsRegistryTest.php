<?php

declare(strict_types = 1);

use App\Services\Docs\DocsRegistry;

test('collections follow the configured order and default their directory from the key', function (): void {
    $registry = new DocsRegistry([
        'system' => ['title' => 'System', 'path' => 'docs'],
        'api'    => ['title' => 'API Reference', 'path' => '/docs/api/', 'description' => 'The API.'],
    ]);

    expect($registry->collections()->keys()->all())->toBe(['system', 'api'])
        ->and($registry->find('api'))
        ->title->toBe('API Reference')
        ->path->toBe('docs/api')
        ->description->toBe('The API.')
        ->and($registry->find('system')->url())->toBe(url('docs'))
        ->and($registry->find('api')->pageUrl('intro'))->toBe(url('docs/api/intro'))
        ->and($registry->find('api')->markdownUrl('intro'))->toBe(url('docs/api/intro.md'))
        ->and($registry->find('missing'))->toBeNull()
        ->and($registry->links())->toBe([
            ['key' => 'system', 'title' => 'System', 'url' => url('docs')],
            ['key' => 'api', 'title' => 'API Reference', 'url' => url('docs/api')],
        ]);
});

test('an invalid definition throws', function (array $definitions, string $message): void {
    expect(fn() => (new DocsRegistry($definitions))->collections())
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'missing title'   => [['api' => ['path' => 'docs/api']], 'Docs collection [api]: [title] is required.'],
    'bad path'        => [['api' => ['title' => 'API', 'path' => 'Docs/API']], 'Docs collection [api]: [path] must be lowercase URL segments'],
    'bad key'         => [['Api Docs' => ['title' => 'API', 'path' => 'docs/api']], 'Docs collection [Api Docs]: key must match'],
    'duplicate paths' => [['a' => ['title' => 'A', 'path' => 'docs'], 'b' => ['title' => 'B', 'path' => 'docs']], 'Docs collections [a, b] share the path [docs]'],
]);

test('the configured collections are valid and no outer page hides an inner collection', function (): void {
    $collections = app(DocsRegistry::class)->collections();

    expect($collections)->not->toBeEmpty();

    foreach ($collections as $outer) {
        foreach ($collections as $inner) {
            if (!str_starts_with($inner->path, $outer->path . '/')) {
                continue;
            }

            $segment = explode('/', substr($inner->path, strlen($outer->path) + 1))[0];

            expect($outer->find($segment))->toBeNull("Page [{$segment}] in [{$outer->key}] is hidden by collection [{$inner->key}].");
        }
    }
});
