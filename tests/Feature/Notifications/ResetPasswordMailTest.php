<?php

declare(strict_types = 1);

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Carbon;

test('the reset password email keeps its subject and reset link', function (): void {
    $user = User::factory()->create(['name' => 'Ana Souza', 'email' => 'ana.souza@example.com']);

    $mail = new ResetPassword('reset-token-123')->toMail($user);
    $resetUrl = url(route('password.reset', ['token' => 'reset-token-123', 'email' => 'ana.souza@example.com'], false));

    expect($mail->subject)->toBe('Reset Password Notification')
        ->and($mail->viewData['url'])->toBe($resetUrl);
});

test('the reset password email shows the request time in the user timezone and the link expiry', function (): void {
    Carbon::setTestNow('2026-11-13 11:22:00 UTC');
    $user = User::factory()->create(['name' => 'Ana Souza', 'timezone' => 'America/Sao_Paulo']);

    $html = (string) new ResetPassword('reset-token-123')->toMail($user)->render();

    expect($html)
        ->toContain('Use this link within 60 minutes to choose a new password.')
        ->toContain('Account security')
        ->toContain('Reset your password')
        ->toContain('Hi Ana,')
        ->toContain('Choose a new password')
        ->toContain('Nov 13, 2026 at 8:22 AM -03')
        ->toContain('in 60 minutes')
        ->toContain('ask for this?')
        ->toContain('Button not working?')
        ->toContain('You received this email because a password reset was requested for your Chronos account.');
});

test('the reset password email falls back to UTC when the user has no timezone', function (): void {
    Carbon::setTestNow('2026-11-13 11:22:00 UTC');
    $user = User::factory()->create(['timezone' => null]);

    $html = (string) new ResetPassword('reset-token-123')->toMail($user)->render();

    expect($html)->toContain('Nov 13, 2026 at 11:22 AM UTC');
});

test('the plain-text reset password email contains the reset link and details', function (): void {
    $user = User::factory()->create(['email' => 'ana.souza@example.com']);

    $mail = new ResetPassword('reset-token-123')->toMail($user);
    $text = (string) app(Markdown::class)->renderText($mail->markdown, $mail->data());

    expect($text)
        ->toContain('/reset-password/reset-token-123')
        ->toContain('Requested')
        ->toContain('Link expires')
        ->not->toContain('<td');
});
