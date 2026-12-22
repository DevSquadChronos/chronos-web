<?php

declare(strict_types = 1);

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;

test('login screen can be rendered', function (): void {
    $response = $this->get(route('login'));

    $response->assertOk();
    $response->assertInertia(fn(Assert $page) => $page->component('auth/login'));
});

test('users can authenticate using the login screen', function (): void {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email'    => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('home', absolute: false));
});

test('login always remembers the user, without a remember checkbox', function (): void {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email'    => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    expect($user->fresh()->remember_token)->not->toBeNull();
});

test('users can not authenticate with invalid password', function (): void {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email'    => $user->email,
        'password' => 'wrong-password',
    ]);

    $this->assertGuest();
});

test('users can logout', function (): void {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $response->assertRedirect(route('home'));

    $this->assertGuest();
});

test('logout clears the Inertia history so the back button cannot reveal privileged pages', function (): void {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $response->assertSessionHas(SessionKey::CLEAR_HISTORY, true);
});

test('users are rate limited', function (): void {
    $user = User::factory()->create();

    RateLimiter::increment(md5('login' . implode('|', [$user->email, '127.0.0.1'])), amount: 5);

    $response = $this->post(route('login.store'), [
        'email'    => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertTooManyRequests();
});

test('signing out through json answers without content', function (): void {
    $this->actingAs(User::factory()->create())
        ->postJson(route('logout'))
        ->assertNoContent();

    $this->assertGuest();
});
