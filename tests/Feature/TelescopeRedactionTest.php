<?php

declare(strict_types = 1);

use App\Providers\TelescopeServiceProvider;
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
