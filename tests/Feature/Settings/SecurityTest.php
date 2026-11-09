<?php

declare(strict_types = 1);

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('security page is displayed', function (): void {
    $user = User::factory()->create();

    actingAs($user)
        ->get(route('security.edit'))
        ->assertInertia(
            fn(Assert $page) => $page
                ->component('settings/security')
                ->where('hasPassword', true),
        );
});

test('security page is displayed for accounts with no password', function (): void {
    $user = User::factory()->create(['password' => null]);

    actingAs($user)
        ->get(route('security.edit'))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->component('settings/security')
                ->where('hasPassword', false),
        );
});

test('password can be updated', function (): void {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password'      => 'password',
            'password'              => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('security.edit'));

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();
});

test('correct password must be provided to update password', function (): void {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password'      => 'wrong-password',
            'password'              => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

    $response
        ->assertSessionHasErrors('current_password')
        ->assertRedirect(route('security.edit'));
});

test('a user with no password can set one without providing a current password', function (): void {
    $user = User::factory()->create(['password' => null]);

    $response = $this
        ->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'password'              => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('security.edit'));

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();
});
