<?php

declare(strict_types = 1);

use App\Providers\TelescopeServiceProvider;
use Laravel\Telescope\IncomingEntry;
use Laravel\Telescope\Telescope;

test('telescope hides git remote urls so reported credentials are never recorded', function (): void {
    app()->register(TelescopeServiceProvider::class);

    expect(Telescope::$hiddenRequestParameters)->toContain('url', 'previous_url');
});

test('telescope hides suspicious activity details so reported commands are never recorded', function (): void {
    app()->register(TelescopeServiceProvider::class);

    expect(Telescope::$hiddenRequestParameters)->toContain('details');
});

test('telescope hides two-factor recovery codes and secrets', function (): void {
    app()->register(TelescopeServiceProvider::class);

    expect(Telescope::$hiddenRequestParameters)->toContain('recovery_code')
        ->and(Telescope::$hiddenResponseParameters)->toContain('secretKey', 'svg', 'url');
});

test('telescope never records sign-in requests, and outside local keeps only failures', function (string $uri, int $status, bool $recorded): void {
    Telescope::$filterUsing = [];
    app()->register(TelescopeServiceProvider::class, force: true);

    $entry = IncomingEntry::make(['uri' => $uri, 'response_status' => $status])->type('request');

    expect(collect(Telescope::$filterUsing)->every(fn(Closure $filter): bool => $filter($entry)))->toBe($recorded);
})->with([
    'failed desktop sign-in' => ['api/auth/token', 500, false],
    'failed two-factor'      => ['two-factor-challenge', 500, false],
    'failed oauth'           => ['oauth/authorize?client_id=1', 500, false],
    'failed page'            => ['acme/reports', 500, true],
    'successful page'        => ['acme/reports', 200, false],
]);
