<?php

declare(strict_types = 1);

use App\Models\MemberPreference;
use App\Models\User;

const PREFERENCES_URL = '/api/auth/preferences';

const DEFAULT_TRACK_REMINDER = ['enabled' => false, 'first_reminder_minutes' => 2];

test('a member who never saved anything gets the defaults', function (): void {
    $user = User::factory()->create();

    $response = $this->withHeaders(tokenHeaderFor($user))->getJson(PREFERENCES_URL);

    $response->assertOk()
        ->assertExactJson(['track_reminder' => DEFAULT_TRACK_REMINDER, 'updated_at' => null]);
    expect(MemberPreference::query()->count())->toBe(0);
});

test('a saved preference is returned with its timestamp', function (): void {
    $this->freezeTime();
    $user = User::factory()->create();
    MemberPreference::factory()->for($user)->create([
        'track_reminder_enabled'                => true,
        'track_reminder_first_reminder_minutes' => 15,
    ]);

    $this->withHeaders(tokenHeaderFor($user))->getJson(PREFERENCES_URL)
        ->assertOk()
        ->assertExactJson([
            'track_reminder' => ['enabled' => true, 'first_reminder_minutes' => 15],
            'updated_at'     => now()->toIso8601String(),
        ]);
});

test('patching enabled changes only enabled', function (): void {
    $user = User::factory()->create();

    $this->withHeaders(tokenHeaderFor($user))
        ->patchJson(PREFERENCES_URL, ['track_reminder' => ['enabled' => true]])
        ->assertOk()
        ->assertJsonPath('track_reminder', ['enabled' => true, 'first_reminder_minutes' => 2]);

    expect(MemberPreference::query()->where('user_id', $user->id)->sole())
        ->track_reminder_enabled->toBeTrue()
        ->track_reminder_first_reminder_minutes->toBe(2);
});

test('patching first_reminder_minutes changes only the minutes', function (): void {
    $user = User::factory()->create();

    $this->withHeaders(tokenHeaderFor($user))
        ->patchJson(PREFERENCES_URL, ['track_reminder' => ['first_reminder_minutes' => 5]])
        ->assertOk()
        ->assertJsonPath('track_reminder', ['enabled' => false, 'first_reminder_minutes' => 5]);
});

test('patching merges with what was saved before', function (): void {
    $user    = User::factory()->create();
    $headers = tokenHeaderFor($user);

    $this->withHeaders($headers)->patchJson(PREFERENCES_URL, ['track_reminder' => ['enabled' => true]])->assertOk();
    $response = $this->withHeaders($headers)->patchJson(PREFERENCES_URL, ['track_reminder' => ['first_reminder_minutes' => 30]]);

    $response->assertOk()
        ->assertJsonPath('track_reminder', ['enabled' => true, 'first_reminder_minutes' => 30]);
    $this->withHeaders($headers)->getJson(PREFERENCES_URL)
        ->assertJsonPath('track_reminder', ['enabled' => true, 'first_reminder_minutes' => 30]);
});

test('the minutes boundaries 1 and 120 are accepted', function (int $minutes): void {
    $user = User::factory()->create();

    $this->withHeaders(tokenHeaderFor($user))
        ->patchJson(PREFERENCES_URL, ['track_reminder' => ['first_reminder_minutes' => $minutes]])
        ->assertOk()
        ->assertJsonPath('track_reminder.first_reminder_minutes', $minutes);
})->with([1, 120]);

test('invalid payloads are rejected with the offending keys', function (array $payload, string $errorKey): void {
    $user = User::factory()->create();

    $this->withHeaders(tokenHeaderFor($user))
        ->patchJson(PREFERENCES_URL, $payload)
        ->assertUnprocessable()
        ->assertJsonStructure(['message', 'errors' => [$errorKey]]);

    expect(MemberPreference::query()->count())->toBe(0);
})->with([
    'enabled as string'         => [['track_reminder' => ['enabled' => 'yes']], 'track_reminder.enabled'],
    'enabled as truthy string'  => [['track_reminder' => ['enabled' => '1']], 'track_reminder.enabled'],
    'enabled as integer'        => [['track_reminder' => ['enabled' => 1]], 'track_reminder.enabled'],
    'enabled null'              => [['track_reminder' => ['enabled' => null]], 'track_reminder.enabled'],
    'minutes below range'       => [['track_reminder' => ['first_reminder_minutes' => 0]], 'track_reminder.first_reminder_minutes'],
    'minutes above range'       => [['track_reminder' => ['first_reminder_minutes' => 121]], 'track_reminder.first_reminder_minutes'],
    'minutes negative'          => [['track_reminder' => ['first_reminder_minutes' => -1]], 'track_reminder.first_reminder_minutes'],
    'minutes as float'          => [['track_reminder' => ['first_reminder_minutes' => 2.5]], 'track_reminder.first_reminder_minutes'],
    'minutes as numeric string' => [['track_reminder' => ['first_reminder_minutes' => '5']], 'track_reminder.first_reminder_minutes'],
    'minutes null'              => [['track_reminder' => ['first_reminder_minutes' => null]], 'track_reminder.first_reminder_minutes'],
    'unknown top-level key'     => [['theme' => 'dark'], 'track_reminder'],
    'unknown nested key'        => [['track_reminder' => ['volume' => 3]], 'track_reminder'],
    'empty payload'             => [[], 'track_reminder'],
    'empty group'               => [['track_reminder' => []], 'track_reminder'],
    'group is not an object'    => [['track_reminder' => true], 'track_reminder'],
]);

test('one invalid value rejects the whole patch and saves nothing', function (): void {
    $user = User::factory()->create();

    $this->withHeaders(tokenHeaderFor($user))
        ->patchJson(PREFERENCES_URL, ['track_reminder' => ['enabled' => false, 'first_reminder_minutes' => 500]])
        ->assertUnprocessable();

    expect(MemberPreference::query()->count())->toBe(0);
});

test('both endpoints require authentication', function (): void {
    $this->getJson(PREFERENCES_URL)->assertUnauthorized();
    $this->patchJson(PREFERENCES_URL, ['track_reminder' => ['enabled' => false]])->assertUnauthorized();
});

test('a member only reads and writes their own preferences', function (): void {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    MemberPreference::factory()->for($owner)->create([
        'track_reminder_enabled'                => true,
        'track_reminder_first_reminder_minutes' => 99,
    ]);

    $this->withHeaders(tokenHeaderFor($other))->getJson(PREFERENCES_URL)
        ->assertOk()
        ->assertJsonPath('track_reminder', DEFAULT_TRACK_REMINDER);

    $this->withHeaders(tokenHeaderFor($other))
        ->patchJson(PREFERENCES_URL, ['track_reminder' => ['first_reminder_minutes' => 7]])
        ->assertOk();

    expect($owner->preferences()->sole())
        ->track_reminder_enabled->toBeTrue()
        ->track_reminder_first_reminder_minutes->toBe(99);
});

test('a member identifier in the payload is ignored', function (): void {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    $this->withHeaders(tokenHeaderFor($owner))
        ->patchJson(PREFERENCES_URL, ['user_id' => $other->id, 'track_reminder' => ['enabled' => true]])
        ->assertOk();

    expect($owner->preferences()->count())->toBe(1)
        ->and($other->preferences()->count())->toBe(0);
});

test('repeating the same patch is a no-op that keeps updated_at', function (): void {
    $this->freezeTime();
    $user    = User::factory()->create();
    $headers = tokenHeaderFor($user);
    $payload = ['track_reminder' => ['enabled' => true, 'first_reminder_minutes' => 10]];

    $first = $this->withHeaders($headers)->patchJson(PREFERENCES_URL, $payload)->assertOk();
    $this->travel(5)->minutes();
    $second = $this->withHeaders($headers)->patchJson(PREFERENCES_URL, $payload)->assertOk();

    expect($second->json())->toBe($first->json())
        ->and($first->json('updated_at'))->not->toBeNull();
});

test('updated_at advances when a value changes', function (): void {
    $this->freezeTime();
    $user    = User::factory()->create();
    $headers = tokenHeaderFor($user);

    $first = $this->withHeaders($headers)->patchJson(PREFERENCES_URL, ['track_reminder' => ['enabled' => true]]);
    $this->travel(5)->minutes();
    $second = $this->withHeaders($headers)->patchJson(PREFERENCES_URL, ['track_reminder' => ['enabled' => false]]);

    expect($second->json('updated_at'))->not->toBe($first->json('updated_at'));
});

test('patching the defaults for a member without a row changes nothing', function (): void {
    $user = User::factory()->create();

    $this->withHeaders(tokenHeaderFor($user))
        ->patchJson(PREFERENCES_URL, ['track_reminder' => ['enabled' => false, 'first_reminder_minutes' => 2]])
        ->assertOk()
        ->assertExactJson(['track_reminder' => DEFAULT_TRACK_REMINDER, 'updated_at' => null]);

    expect(MemberPreference::query()->count())->toBe(0);
});

test('the preferences endpoints share the default api throttle', function (): void {
    $user    = User::factory()->create();
    $headers = tokenHeaderFor($user);

    for ($attempt = 1; $attempt <= 60; $attempt++) {
        $this->withHeaders($headers)->getJson(PREFERENCES_URL)->assertOk();
    }

    $this->withHeaders($headers)->getJson(PREFERENCES_URL)->assertTooManyRequests();
    $this->withHeaders($headers)
        ->patchJson(PREFERENCES_URL, ['track_reminder' => ['enabled' => false]])
        ->assertTooManyRequests();
    expect(MemberPreference::query()->count())->toBe(0);
});

test('auth/me carries the preferences next to the unchanged member key', function (): void {
    $user = User::factory()->create(['email' => 'member@example.com']);
    MemberPreference::factory()->for($user)->create(['track_reminder_first_reminder_minutes' => 9]);

    $response = $this->withHeaders(tokenHeaderFor($user))->getJson('/api/auth/me');

    $response->assertOk()
        ->assertJsonPath('member.email', 'member@example.com')
        ->assertJsonPath('preferences.track_reminder', ['enabled' => false, 'first_reminder_minutes' => 9]);
});

test('auth/me carries the defaults when nothing was saved', function (): void {
    $user = User::factory()->create();

    $this->withHeaders(tokenHeaderFor($user))->getJson('/api/auth/me')
        ->assertOk()
        ->assertJsonPath('preferences.track_reminder', DEFAULT_TRACK_REMINDER);
});
