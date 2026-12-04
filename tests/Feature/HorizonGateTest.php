<?php

declare(strict_types = 1);

use App\Models\User;
use Illuminate\Support\Facades\Gate;

test('only users whose email is on the allowed list can view horizon', function (string $email, bool $allowed): void {
    config(['horizon.allowed_emails' => ['ops@example.com', 'dev@example.com']]);

    $user = User::factory()->create(['email' => $email]);

    expect(Gate::forUser($user)->allows('viewHorizon'))->toBe($allowed);
})->with([
    'allowed email'                     => ['ops@example.com', true],
    'second allowed email'              => ['dev@example.com', true],
    'other email'                       => ['someone@example.com', false],
    'allowed email in a different case' => ['OPS@example.com', false],
]);

test('a user with an allowed but unverified email cannot view horizon', function (): void {
    config(['horizon.allowed_emails' => ['ops@example.com']]);

    $user = User::factory()->unverified()->create(['email' => 'ops@example.com']);

    expect(Gate::forUser($user)->allows('viewHorizon'))->toBeFalse();
});

test('a guest cannot view horizon', function (): void {
    config(['horizon.allowed_emails' => ['ops@example.com']]);

    expect(Gate::allows('viewHorizon'))->toBeFalse();
});

test('the allowed horizon emails are read from a comma separated environment value', function (?string $environmentValue, array $expected): void {
    $previousEnv    = data_get($_ENV, 'HORIZON_ALLOWED_EMAILS');
    $previousServer = data_get($_SERVER, 'HORIZON_ALLOWED_EMAILS');

    unset($_ENV['HORIZON_ALLOWED_EMAILS'], $_SERVER['HORIZON_ALLOWED_EMAILS']);

    if (!is_null($environmentValue)) {
        $_ENV['HORIZON_ALLOWED_EMAILS'] = $_SERVER['HORIZON_ALLOWED_EMAILS'] = $environmentValue;
    }

    try {
        $horizon = require config_path('horizon.php');
    } finally {
        unset($_ENV['HORIZON_ALLOWED_EMAILS'], $_SERVER['HORIZON_ALLOWED_EMAILS']);

        if (!is_null($previousEnv)) {
            $_ENV['HORIZON_ALLOWED_EMAILS'] = $previousEnv;
        }

        if (!is_null($previousServer)) {
            $_SERVER['HORIZON_ALLOWED_EMAILS'] = $previousServer;
        }
    }

    expect($horizon['allowed_emails'])->toBe($expected);
})->with([
    'not set'                        => [null, ['dev@devsquad.com']],
    'several emails with whitespace' => [' ops@example.com , dev@example.com ', ['ops@example.com', 'dev@example.com']],
    'empty entries'                  => ['ops@example.com,, ,', ['ops@example.com']],
    'empty value'                    => ['', ['dev@devsquad.com']],
]);
