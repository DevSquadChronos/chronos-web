<?php

declare(strict_types = 1);

use App\Models\User;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

test('the Sidecar panel lists users by their name', function (): void {
    config(['devsquad-sidecar.enabled' => true]);

    $user = User::factory()->create(['name' => 'Ada Lovelace']);

    getJson('/__devsquad-sidecar/users')
        ->assertOk()
        ->assertJsonFragment(['id' => $user->id, 'name' => 'Ada Lovelace', 'email' => $user->email]);
});

test('the Sidecar script is injected into pages when it is enabled', function (): void {
    config(['devsquad-sidecar.enabled' => true]);

    get(route('login'))
        ->assertOk()
        ->assertSee('<meta name="csrf-token"', false)
        ->assertSee('/__devsquad-sidecar/assets/js', false);
});

test('the Sidecar script is not injected when it is disabled', function (): void {
    get(route('login'))
        ->assertOk()
        ->assertDontSee('/__devsquad-sidecar/assets/js', false);
});
