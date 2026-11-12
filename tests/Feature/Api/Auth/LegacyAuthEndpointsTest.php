<?php

declare(strict_types = 1);

use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

test('the legacy sign-in entry point no longer exists', function (string $method, string $uri): void {
    $this->json($method, $uri)->assertNotFound();
})->with([
    'password login'       => ['POST', '/api/auth/login'],
    'google redirect'      => ['GET', '/api/auth/google/redirect'],
    'google callback'      => ['GET', '/api/auth/google/callback'],
    'google code exchange' => ['POST', '/api/auth/google/exchange'],
]);

test('a correct password for a user with two-factor enabled no longer yields an API token', function (): void {
    $user = User::factory()->withTwoFactor()->create(['email' => 'member@example.com']);

    $this->postJson('/api/auth/login', [
        'email'    => 'member@example.com',
        'password' => 'password',
    ])->assertNotFound();

    expect(PersonalAccessToken::query()->where('tokenable_id', $user->id)->exists())->toBeFalse();
});
