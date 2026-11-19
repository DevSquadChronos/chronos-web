<?php

declare(strict_types = 1);

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Mail\Markdown;

test('the verify email keeps its subject and shows the Chronos content', function (): void {
    $user = User::factory()->unverified()->create(['name' => 'Ana Souza']);

    $mail = new VerifyEmail()->toMail($user);
    $html = (string) $mail->render();

    expect($mail->subject)->toBe('Verify your email address')
        ->and($html)
        ->toContain('One click and your Chronos workspace is ready.')
        ->toContain('Almost there')
        ->toContain('Confirm your email to start tracking')
        ->toContain('Hi Ana,')
        ->toContain('Verify email address')
        ->toContain("/email/verify/{$user->id}/")
        ->toContain('This link expires in 60 minutes.')
        ->toContain('Button not working?')
        ->toContain('You received this email because this address was used to sign up for Chronos.');
});

test('the plain-text verify email contains the verification link', function (): void {
    $user = User::factory()->unverified()->create(['name' => 'Ana Souza']);

    $mail = new VerifyEmail()->toMail($user);
    $text = (string) app(Markdown::class)->renderText($mail->markdown, $mail->data());

    expect($text)
        ->toContain('Confirm your email to start tracking')
        ->toContain("/email/verify/{$user->id}/")
        ->not->toContain('<h1');
});

test('the verify email greets a user without a name generically', function (): void {
    $user = User::factory()->unverified()->create(['name' => ' ']);

    $html = (string) new VerifyEmail()->toMail($user)->render();

    expect($html)->toContain('Hi there,');
});
