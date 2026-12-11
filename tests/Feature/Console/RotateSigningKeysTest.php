<?php

declare(strict_types = 1);

use App\Models\SigningKey;
use App\Models\User;

test('rotating by user id deletes only that users key', function (): void {
    $target = SigningKey::factory()->create();
    $other  = SigningKey::factory()->create();

    $this->artisan('signing-key:rotate', ['user' => (string) $target->user_id])
        ->doesntExpectOutputToContain($target->key_id)
        ->assertSuccessful();

    expect(SigningKey::query()->whereKey($target->id)->exists())->toBeFalse()
        ->and(SigningKey::query()->whereKey($other->id)->exists())->toBeTrue();
});

test('rotating by email deletes only that users key', function (): void {
    $user   = User::factory()->create(['email' => 'rotate-me@example.com']);
    $target = SigningKey::factory()->for($user)->create();
    $other  = SigningKey::factory()->create();

    $this->artisan('signing-key:rotate', ['user' => 'rotate-me@example.com'])->assertSuccessful();

    expect(SigningKey::query()->whereKey($target->id)->exists())->toBeFalse()
        ->and(SigningKey::query()->whereKey($other->id)->exists())->toBeTrue();
});

test('rotating a user without a key succeeds and changes nothing', function (): void {
    $user  = User::factory()->create();
    $other = SigningKey::factory()->create();

    $this->artisan('signing-key:rotate', ['user' => (string) $user->id])->assertSuccessful();

    expect(SigningKey::query()->count())->toBe(1)
        ->and(SigningKey::query()->whereKey($other->id)->exists())->toBeTrue();
});

test('rotating everyone with --force deletes every key without asking', function (): void {
    SigningKey::factory()->count(3)->create();

    $this->artisan('signing-key:rotate', ['--all' => true, '--force' => true])->assertSuccessful();

    expect(SigningKey::query()->count())->toBe(0);
});

test('rotating everyone asks for confirmation and a refusal keeps the keys', function (): void {
    SigningKey::factory()->count(2)->create();

    $this->artisan('signing-key:rotate', ['--all' => true])
        ->expectsConfirmation('Rotate the signing key of every user? Each user gets one 409 on the next signed request.', 'no')
        ->assertSuccessful();

    expect(SigningKey::query()->count())->toBe(2);
});

test('rotating everyone asks for confirmation and accepting deletes the keys', function (): void {
    SigningKey::factory()->count(2)->create();

    $this->artisan('signing-key:rotate', ['--all' => true])
        ->expectsConfirmation('Rotate the signing key of every user? Each user gets one 409 on the next signed request.', 'yes')
        ->assertSuccessful();

    expect(SigningKey::query()->count())->toBe(0);
});

test('giving neither a user nor --all fails and changes nothing', function (): void {
    SigningKey::factory()->create();

    $this->artisan('signing-key:rotate')->assertFailed();

    expect(SigningKey::query()->count())->toBe(1);
});

test('giving both a user and --all fails and changes nothing', function (): void {
    $key = SigningKey::factory()->create();

    $this->artisan('signing-key:rotate', ['user' => (string) $key->user_id, '--all' => true, '--force' => true])->assertFailed();

    expect(SigningKey::query()->count())->toBe(1);
});

test('an unknown user fails and changes nothing', function (): void {
    SigningKey::factory()->create();

    $this->artisan('signing-key:rotate', ['user' => 'nobody@example.com'])->assertFailed();

    expect(SigningKey::query()->count())->toBe(1);
});
