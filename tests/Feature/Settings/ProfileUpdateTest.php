<?php

declare(strict_types = 1);

use App\Enums\Can;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('profile page is displayed', function (): void {
    $user = User::factory()->create();

    actingAs($user)
        ->get(route('profile.edit'))
        ->assertOk();
});

test('profile information can be updated', function (): void {
    $user = User::factory()->create();

    actingAs($user)
        ->patch(route('profile.update'), [
            'name'  => 'Test User',
            'email' => 'test@example.com',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'))
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', 'Profile updated.');

    $user->refresh();

    expect($user->name)->toBe('Test User')
        ->and($user->email)->toBe('test@example.com')
        ->and($user->email_verified_at)->toBeNull();
});

test('email verification status is unchanged when the email address is unchanged', function (): void {
    $user = User::factory()->create();

    actingAs($user)
        ->patch(route('profile.update'), [
            'name'  => 'Test User',
            'email' => $user->email,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('user can delete their account', function (): void {
    $user = User::factory()->create();

    actingAs($user)
        ->delete(route('profile.destroy'), [
            'password' => 'password',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertGuest();

    expect($user->fresh())->toBeNull();
});

test('deleting an account with permissions assigned removes it without a foreign key error', function (): void {
    seedPermissions();

    $user = User::factory()->can(Can::AccessAdmin)->create();

    actingAs($user)
        ->delete(route('profile.destroy'), [
            'password' => 'password',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    expect($user->fresh())->toBeNull();
});

test('correct password must be provided to delete account', function (): void {
    $user = User::factory()->create();

    actingAs($user)
        ->from(route('profile.edit'))
        ->delete(route('profile.destroy'), [
            'password' => 'wrong-password',
        ])
        ->assertSessionHasErrors('password')
        ->assertRedirect(route('profile.edit'));

    expect($user->fresh())->not->toBeNull();
});

test('a Google-only account can delete itself without a password', function (): void {
    $user = User::factory()->create(['password' => null]);

    actingAs($user)
        ->delete(route('profile.destroy'))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertGuest();

    expect($user->fresh())->toBeNull();
});

test('danger zone page is displayed', function (): void {
    $user = User::factory()->create();

    actingAs($user)
        ->get(route('profile.dangerZone'))
        ->assertOk();
});

test('danger zone page reports whether the account has a password', function (): void {
    $withPassword    = User::factory()->create();
    $withoutPassword = User::factory()->create(['password' => null]);

    actingAs($withPassword)
        ->get(route('profile.dangerZone'))
        ->assertInertia(fn(Assert $page) => $page->where('hasPassword', true));

    actingAs($withoutPassword)
        ->get(route('profile.dangerZone'))
        ->assertInertia(fn(Assert $page) => $page->where('hasPassword', false));
});

test('an impersonation session cannot change the email address', function (): void {
    $user = User::factory()->create(['name' => 'Member', 'email' => 'member@example.com']);

    actingAs($user)
        ->withSession(['impersonate' => $user->id])
        ->patch(route('profile.update'), ['name' => 'Renamed', 'email' => 'impersonator@example.com'])
        ->assertForbidden();

    expect($user->refresh())
        ->email->toBe('member@example.com')
        ->name->toBe('Member');
});

test('an impersonation session can still update the name when the email stays the same', function (): void {
    $user = User::factory()->create(['email' => 'member@example.com']);

    actingAs($user)
        ->withSession(['impersonate' => $user->id])
        ->patch(route('profile.update'), ['name' => 'Renamed', 'email' => 'member@example.com'])
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh())
        ->name->toBe('Renamed')
        ->email_verified_at->not->toBeNull();
});
