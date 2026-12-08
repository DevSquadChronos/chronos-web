<?php

declare(strict_types = 1);

use App\Models\User;
use App\Notifications\ExistingAccountRegistrationAttempted;
use Illuminate\Mail\Markdown;

test('the existing account email keeps its subject and offers log in and reset password', function (): void {
    $user = User::factory()->make(['name' => 'Ana Souza']);

    $mail = new ExistingAccountRegistrationAttempted()->toMail($user);
    $html = (string) $mail->render();

    expect($mail->subject)->toBe('Someone tried to register with your email')
        ->and($html)
        ->toContain('Someone tried to create a new account with your email address.')
        ->toContain('Security notice')
        ->toContain('Someone tried to sign up with your email')
        ->toContain('Hi Ana,')
        ->toContain('Someone just tried to create an account using this email address, which is already registered.')
        ->toContain('href="' . route('login') . '"')
        ->toContain('href="' . route('password.request') . '"')
        ->toContain('If you did not attempt this, no action is needed. Your account is safe.')
        ->toContain('Button not working?')
        ->toContain('You received this security notice because your email address is registered with Chronos.');
});

test('the plain-text existing account email contains both links', function (): void {
    $user = User::factory()->make(['name' => 'Ana Souza']);

    $mail = new ExistingAccountRegistrationAttempted()->toMail($user);
    $text = (string) app(Markdown::class)->renderText($mail->markdown, $mail->data());

    expect($text)
        ->toContain(route('login'))
        ->toContain(route('password.request'));
});
