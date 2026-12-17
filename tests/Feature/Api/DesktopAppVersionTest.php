<?php

declare(strict_types = 1);

use App\Models\User;

function desktopToken(): string
{
    return User::factory()->create()->createToken('chronos-app')->plainTextToken;
}

test('any desktop app version is accepted when no minimum is configured', function (): void {
    config(['services.chronos_app.minimum_version' => null]);

    $this->withToken(desktopToken())->getJson('/api/auth/me')->assertOk();
});

test('a desktop app older than the minimum version gets 426 with the update details', function (): void {
    config([
        'services.chronos_app.minimum_version' => '1.2.0',
        'services.chronos_app.download_url'    => 'https://chronos.example.com/download',
    ]);

    $response = $this->withToken(desktopToken())
        ->withHeader('X-Chronos-App-Version', '1.1.9')
        ->getJson('/api/auth/me');

    $response->assertStatus(426);
    $response->assertExactJson([
        'message'         => 'This version of the Chronos desktop app is no longer supported. Update to continue.',
        'minimum_version' => '1.2.0',
        'download_url'    => 'https://chronos.example.com/download',
    ]);
});

test('a desktop app version below the minimum gets 426', function (?string $version): void {
    config(['services.chronos_app.minimum_version' => '1.2.0']);

    $request = $this->withToken(desktopToken());

    if ($version !== null) {
        $request->withHeader('X-Chronos-App-Version', $version);
    }

    $request->getJson('/api/auth/me')->assertStatus(426);
})->with([
    'missing header' => [null],
    'empty header'   => [''],
    'not a version'  => ['latest'],
    'pre-release'    => ['1.2.0-beta.1'],
]);

test('a desktop app at or above the minimum version is accepted', function (string $version): void {
    config(['services.chronos_app.minimum_version' => '1.2.0']);

    $this->withToken(desktopToken())
        ->withHeader('X-Chronos-App-Version', $version)
        ->getJson('/api/auth/me')
        ->assertOk();
})->with(['1.2.0', '1.2.1', '1.10.0', '2.0.0']);

test('desktop sign-in from an outdated app gets 426 before the code is checked', function (): void {
    config(['services.chronos_app.minimum_version' => '1.2.0']);

    $this->withHeader('X-Chronos-App-Version', '1.0.0')
        ->postJson('/api/auth/desktop/token', ['code' => 'unused', 'code_verifier' => 'unused'])
        ->assertStatus(426);
});
