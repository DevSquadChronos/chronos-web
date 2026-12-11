<?php

declare(strict_types = 1);

use App\Models\User;
use App\Notifications\ExistingAccountRegistrationAttempted;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Features;

beforeEach(function (): void {
    $this->skipUnlessFortifyHas(Features::registration());
});

test('registration screen can be rendered', function (): void {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('new users can register without being logged in automatically', function (): void {
    Notification::fake();

    $response = $this->post(route('register.store'), [
        'name'                  => 'Test User',
        'email'                 => 'test@example.com',
        'password'              => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertGuest();
    $response->assertRedirect(route('login'));
    $response->assertSessionHas('status');

    $user = User::query()->where('email', 'test@example.com')->first();
    expect($user)->not->toBeNull();

    Notification::assertSentTo($user, Illuminate\Auth\Notifications\VerifyEmail::class);
});

test('registering with an existing email does not create a duplicate account or log in', function (): void {
    Notification::fake();

    $existingUser = User::factory()->create(['email' => 'test@example.com']);

    $response = $this->post(route('register.store'), [
        'name'                  => 'Test User',
        'email'                 => 'test@example.com',
        'password'              => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertGuest();
    $response->assertRedirect(route('login'));
    $response->assertSessionHas('status');

    expect(User::query()->where('email', 'test@example.com')->count())->toBe(1);

    Notification::assertSentTo($existingUser, ExistingAccountRegistrationAttempted::class);
});

test('registering with an existing email returns the same response as a successful registration', function (): void {
    Notification::fake();

    User::factory()->create(['email' => 'duplicate@example.com']);

    $duplicateResponse = $this->post(route('register.store'), [
        'name'                  => 'Test User',
        'email'                 => 'duplicate@example.com',
        'password'              => 'password',
        'password_confirmation' => 'password',
    ]);

    $newResponse = $this->post(route('register.store'), [
        'name'                  => 'Another User',
        'email'                 => 'fresh@example.com',
        'password'              => 'password',
        'password_confirmation' => 'password',
    ]);

    expect($duplicateResponse->status())->toBe($newResponse->status())
        ->and($duplicateResponse->headers->get('Location'))->toBe($newResponse->headers->get('Location'))
        ->and($duplicateResponse->getSession()->get('status'))->toBe($newResponse->getSession()->get('status'));
});

test('registration attempts are throttled per email and ip', function (): void {
    Notification::fake();

    $existingUser = User::factory()->create(['email' => 'test@example.com']);

    $registrationPayload = [
        'name'                  => 'Test User',
        'email'                 => 'test@example.com',
        'password'              => 'password',
        'password_confirmation' => 'password',
    ];

    foreach (range(1, 5) as $attempt) {
        $this->post(route('register.store'), $registrationPayload)->assertRedirect(route('login'));
    }

    $throttledResponse = $this->post(route('register.store'), $registrationPayload);

    $throttledResponse->assertTooManyRequests();
    Notification::assertSentToTimes($existingUser, ExistingAccountRegistrationAttempted::class, 5);
});
