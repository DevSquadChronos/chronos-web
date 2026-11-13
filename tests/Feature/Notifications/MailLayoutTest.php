<?php

declare(strict_types = 1);

use Illuminate\Mail\Markdown;
use Illuminate\Notifications\Messages\MailMessage;

function defaultMailMessage(): MailMessage
{
    return new MailMessage()
        ->subject('Plain notification')
        ->line('Your report is ready.')
        ->action('Open report', 'https://example.test/reports/1');
}

test('a plain notification renders inside the Chronos frame', function (): void {
    $html = (string) defaultMailMessage()->render();

    expect($html)
        ->toContain('bgcolor="#140B2E"')
        ->toContain(asset('images/mail/chronos-mark.png'))
        ->toContain('Your report is ready.')
        ->toContain('https://example.test/reports/1')
        ->toContain('Open Chronos')
        ->toContain('href="' . config('app.url') . '"')
        ->toContain('© ' . date('Y') . ' DevSquad Time Tracker · Chronos')
        ->not->toContain('Help center')
        ->not->toContain('Privacy')
        ->not->toContain('All rights reserved');
});

test('the plain-text version of a plain notification keeps its content and links', function (): void {
    $mail = defaultMailMessage();

    $text = (string) app(Markdown::class)->renderText($mail->markdown, $mail->data());

    expect($text)
        ->toContain('Your report is ready.')
        ->toContain('https://example.test/reports/1')
        ->toContain('Open Chronos: ' . config('app.url'))
        ->not->toContain('<table')
        ->not->toContain('<p');
});
