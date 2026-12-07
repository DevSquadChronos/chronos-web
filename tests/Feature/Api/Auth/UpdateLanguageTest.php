<?php

declare(strict_types = 1);

use App\Enums\Language;
use App\Models\User;

test('stores the language the desktop app reports', function (string $value, Language $language): void {
    $user = User::factory()->create();

    $this->withHeaders(tokenHeaderFor($user))
        ->putJson('/api/auth/language', ['language' => $value])
        ->assertOk()
        ->assertJsonPath('member.language', $value);

    expect($user->fresh()->language)->toBe($language);
})->with([
    'portuguese' => ['pt', Language::Pt],
    'spanish'    => ['es', Language::Es],
    'english'    => ['en', Language::En],
]);

test('a member who switches language is stored with the new value', function (): void {
    $user = User::factory()->speaking(Language::Pt)->create();

    $this->withHeaders(tokenHeaderFor($user))->putJson('/api/auth/language', ['language' => 'es'])->assertOk();

    expect($user->fresh()->language)->toBe(Language::Es);
});

test('rejects an unsupported or missing language and keeps the stored one', function (mixed $value): void {
    $user = User::factory()->speaking(Language::Pt)->create();

    $this->withHeaders(tokenHeaderFor($user))
        ->putJson('/api/auth/language', ['language' => $value])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('language');

    expect($user->fresh()->language)->toBe(Language::Pt);
})->with([
    'unsupported' => ['fr'],
    'missing'     => [null],
    'array'       => [['pt']],
]);

test('requires authentication', function (): void {
    $this->putJson('/api/auth/language', ['language' => 'pt'])->assertUnauthorized();
});

test('is throttled', function (): void {
    $user    = User::factory()->create();
    $headers = tokenHeaderFor($user);

    foreach (range(1, 60) as $ignored) {
        $this->withHeaders($headers)->putJson('/api/auth/language', ['language' => 'pt'])->assertOk();
    }

    $this->withHeaders($headers)->putJson('/api/auth/language', ['language' => 'pt'])->assertTooManyRequests();
});

test('the member identity returns the stored language', function (): void {
    $user = User::factory()->speaking(Language::Es)->create();

    $this->withHeaders(tokenHeaderFor($user))
        ->getJson('/api/auth/me')
        ->assertOk()
        ->assertJsonPath('member.language', 'es');
});
