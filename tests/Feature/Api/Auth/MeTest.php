<?php

declare(strict_types = 1);

use App\Models\User;

test('a valid token returns the member identity', function (): void {
    $user  = User::factory()->create(['email' => 'member@example.com']);
    $token = $user->createToken('test')->plainTextToken;

    $response = $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/auth/me');

    $response->assertOk();
    $response->assertJson(['member' => ['email' => 'member@example.com']]);
});

test('a revoked token fails authentication', function (): void {
    $user  = User::factory()->create();
    $token = $user->createToken('test');

    $plainTextToken = $token->plainTextToken;
    $token->accessToken->delete();

    $response = $this->withHeader('Authorization', "Bearer {$plainTextToken}")->getJson('/api/auth/me');

    $response->assertStatus(401);
});

test('an unrecognized token fails authentication', function (): void {
    $response = $this->withHeader('Authorization', 'Bearer garbage-token')->getJson('/api/auth/me');

    $response->assertStatus(401);
});

test('the member profile timezone comes back, falling back to UTC', function (): void {
    $paulista = User::factory()->create(['timezone' => 'America/Sao_Paulo']);
    $unset    = User::factory()->create(['timezone' => null]);

    $this->withHeaders(tokenHeaderFor($paulista))->getJson('/api/auth/me')
        ->assertOk()
        ->assertJsonPath('member.timezone', 'America/Sao_Paulo');

    $this->withHeaders(tokenHeaderFor($unset))->getJson('/api/auth/me')
        ->assertOk()
        ->assertJsonPath('member.timezone', 'UTC');
});
