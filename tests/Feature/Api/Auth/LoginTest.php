<?php

declare(strict_types = 1);

use App\Models\User;

test('correct credentials return a token and the member identity', function (): void {
    $user = User::factory()->create(['email' => 'member@example.com']);

    $response = $this->postJson('/api/auth/login', [
        'email'    => 'member@example.com',
        'password' => 'password',
    ]);

    $response->assertOk();
    $response->assertJsonStructure(['token', 'member' => ['id', 'email', 'name']]);
    expect($response->json('member.email'))->toBe('member@example.com')
        ->and($response->json('token'))->toBeString()->not->toBeEmpty();
});

test('wrong password and unknown email produce byte-identical 401 bodies', function (): void {
    $user = User::factory()->create(['email' => 'member@example.com']);

    $wrongPassword = $this->postJson('/api/auth/login', [
        'email'    => 'member@example.com',
        'password' => 'not-the-password',
    ]);

    $unknownEmail = $this->postJson('/api/auth/login', [
        'email'    => 'nobody@example.com',
        'password' => 'whatever',
    ]);

    $wrongPassword->assertStatus(401);
    $unknownEmail->assertStatus(401);
    expect($wrongPassword->getContent())->toBe($unknownEmail->getContent())
        ->and($wrongPassword->json())->toBe(['error' => 'invalid_credentials']);
});

test('correct credentials with an unverified email return a distinct 403', function (): void {
    User::factory()->unverified()->create(['email' => 'unverified@example.com']);

    $response = $this->postJson('/api/auth/login', [
        'email'    => 'unverified@example.com',
        'password' => 'password',
    ]);

    $response->assertStatus(403);
    $response->assertJson(['error' => 'email_not_verified']);
});

test('the 7th rapid login attempt for the same email and IP is throttled', function (): void {
    User::factory()->create(['email' => 'member@example.com']);

    $payload = ['email' => 'member@example.com', 'password' => 'not-the-password'];

    for ($attempt = 1; $attempt <= 6; $attempt++) {
        $response = $this->postJson('/api/auth/login', $payload);
        $response->assertStatus(401);
    }

    $response = $this->postJson('/api/auth/login', $payload);

    $response->assertStatus(429);
});
