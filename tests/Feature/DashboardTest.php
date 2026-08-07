<?php

declare(strict_types = 1);

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

test('guests are redirected to the login page', function () {
    get(route('dashboard'))
        ->assertRedirect(route('login'));
});

test('unverified users are redirected to verification notice', function () {
    $user = User::factory()->unverified()->create();

    actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route('verification.notice'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();

    actingAs($user)
        ->get(route('dashboard'))
        ->assertOk();
});

test('dashboard returns required props', function () {
    $user = User::factory()->create();

    actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->component('dashboard')
                ->has('registrationsByMonth')
                ->has('inactiveCount')
                ->has('unverifiedCount')
        );
});

test('dashboard counts inactive soft-deleted users correctly', function () {
    $user    = User::factory()->create();
    $deleted = User::factory()->create();
    $deleted->delete();

    actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('inactiveCount', 1)
        );
});

test('dashboard counts unverified users correctly', function () {
    $user = User::factory()->create();
    User::factory()->unverified()->create();

    actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('unverifiedCount', 1)
        );
});

test('registrationsByMonth entries contain month and total keys', function () {
    $user = User::factory()->create();

    $months = actingAs($user)
        ->get(route('dashboard'))
        ->inertiaProps('registrationsByMonth');

    expect(collect($months)->every(
        fn($item) => array_key_exists('month', $item) && array_key_exists('total', $item)
    ))->toBeTrue();
});

test('registrationsByMonth totals are integers', function () {
    $user = User::factory()->create();

    $months = actingAs($user)
        ->get(route('dashboard'))
        ->inertiaProps('registrationsByMonth');

    expect(collect($months)->every(fn($item) => is_int($item['total'])))->toBeTrue();
});
