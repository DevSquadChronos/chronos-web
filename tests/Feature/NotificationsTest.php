<?php

declare(strict_types = 1);

use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;

test('guests cannot get notifications', function () {
    getJson(route('notifications.index'))
        ->assertUnauthorized();
});

test('user gets their unread notifications', function () {
    $user = User::factory()->create();
    $user->notifications()->create([
        'id'   => Illuminate\Support\Str::uuid(),
        'type' => 'App\\Notifications\\TestNotification',
        'data' => ['message' => 'Hello'],
    ]);

    actingAs($user)
        ->getJson(route('notifications.index'))
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonStructure([['id', 'type', 'data', 'read_at', 'created_at']]);
});

test('returns at most 20 notifications', function () {
    $user = User::factory()->create();

    for ($i = 0; $i < 25; $i++) {
        $user->notifications()->create([
            'id'   => Illuminate\Support\Str::uuid(),
            'type' => 'App\\Notifications\\TestNotification',
            'data' => ['index' => $i],
        ]);
    }

    actingAs($user)
        ->getJson(route('notifications.index'))
        ->assertOk()
        ->assertJsonCount(20);
});

test('read notifications are not returned', function () {
    $user = User::factory()->create();
    $user->notifications()->create([
        'id'      => Illuminate\Support\Str::uuid(),
        'type'    => 'App\\Notifications\\TestNotification',
        'data'    => ['message' => 'Read one'],
        'read_at' => now(),
    ]);

    actingAs($user)
        ->getJson(route('notifications.index'))
        ->assertOk()
        ->assertJsonCount(0);
});

test('user only sees their own notifications', function () {
    $user  = User::factory()->create();
    $other = User::factory()->create();
    $other->notifications()->create([
        'id'   => Illuminate\Support\Str::uuid(),
        'type' => 'App\\Notifications\\TestNotification',
        'data' => ['message' => 'Other user'],
    ]);

    actingAs($user)
        ->getJson(route('notifications.index'))
        ->assertOk()
        ->assertJsonCount(0);
});

test('guests cannot mark notifications as read', function () {
    patchJson(route('notifications.read-all'))
        ->assertUnauthorized();
});

test('user can mark all notifications as read', function () {
    $user = User::factory()->create();
    $user->notifications()->create([
        'id'   => Illuminate\Support\Str::uuid(),
        'type' => 'App\\Notifications\\TestNotification',
        'data' => ['message' => 'Test'],
    ]);

    actingAs($user)
        ->patchJson(route('notifications.read-all'))
        ->assertNoContent();

    expect($user->unreadNotifications()->count())->toBe(0);
});

test('readAll does not affect other users notifications', function () {
    $user  = User::factory()->create();
    $other = User::factory()->create();
    $other->notifications()->create([
        'id'   => Illuminate\Support\Str::uuid(),
        'type' => 'App\\Notifications\\TestNotification',
        'data' => ['message' => 'Other'],
    ]);

    actingAs($user)
        ->patchJson(route('notifications.read-all'))
        ->assertNoContent();

    expect($other->unreadNotifications()->count())->toBe(1);
});

test('guests cannot delete notifications', function () {
    deleteJson(route('notifications.delete-all'))
        ->assertUnauthorized();
});

test('user can delete all notifications', function () {
    $user = User::factory()->create();

    $user->notifications()->create([
        'id'   => Illuminate\Support\Str::uuid(),
        'type' => 'App\\Notifications\\TestNotification',
        'data' => ['message' => 'Unread'],
    ]);

    $user->notifications()->create([
        'id'      => Illuminate\Support\Str::uuid(),
        'type'    => 'App\\Notifications\\TestNotification',
        'data'    => ['message' => 'Read'],
        'read_at' => now(),
    ]);

    actingAs($user)
        ->deleteJson(route('notifications.delete-all'))
        ->assertNoContent();

    expect($user->notifications()->count())->toBe(0);
});

test('deleteAll does not affect other users notifications', function () {
    $user  = User::factory()->create();
    $other = User::factory()->create();

    $other->notifications()->create([
        'id'   => Illuminate\Support\Str::uuid(),
        'type' => 'App\\Notifications\\TestNotification',
        'data' => ['message' => 'Other'],
    ]);

    actingAs($user)
        ->deleteJson(route('notifications.delete-all'))
        ->assertNoContent();

    expect($other->notifications()->count())->toBe(1);
});
