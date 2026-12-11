<?php

declare(strict_types = 1);

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Mail\Markdown;

test('the reset password email keeps its subject and reset link', function (): void {
    $user = User::factory()->create(['name' => 'Ana Souza', 'email' => 'ana.souza@example.com']);

    $mail     = new ResetPassword('reset-token-123')->toMail($user);
    $resetUrl = url(route('password.reset', ['token' => 'reset-token-123', 'email' => 'ana.souza@example.com'], false));

    expect($mail->subject)->toBe('Reset your password')
        ->and($mail->viewData['url'])->toBe($resetUrl);
});

test('the reset password email shows the Chronos content and the link expiry', function (): void {
    $user = User::factory()->create(['name' => 'Ana Souza']);

    $html = (string) new ResetPassword('reset-token-123')->toMail($user)->render();

    expect($html)
        ->toContain('Use this link within 60 minutes to choose a new password.')
        ->toContain('Account security')
        ->toContain('Reset your password')
        ->toContain('Hi Ana,')
        ->toContain('Choose a new password')
        ->toContain('This password reset link will expire in 60 minutes.')
        ->toContain('If you did not request a password reset, no further action is required.')
        ->toContain('Button not working?')
        ->toContain('You received this email because a password reset was requested for your Chronos account.');
});

test('the plain-text reset password email contains the reset link and expiry', function (): void {
    $user = User::factory()->create(['email' => 'ana.souza@example.com']);

    $mail = new ResetPassword('reset-token-123')->toMail($user);
    $text = (string) app(Markdown::class)->renderText($mail->markdown, $mail->data());

    expect($text)
        ->toContain('/reset-password/reset-token-123')
        ->toContain('This password reset link will expire in 60 minutes.')
        ->not->toContain('<p');
});
