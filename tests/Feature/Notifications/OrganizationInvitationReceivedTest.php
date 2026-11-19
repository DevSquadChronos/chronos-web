<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Notifications\OrganizationInvitationReceived;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\AnonymousNotifiable;

function invitationMailFor(string $organizationName): Illuminate\Notifications\Messages\MailMessage
{
    $organization = Organization::factory()->make(['name' => $organizationName]);

    return new OrganizationInvitationReceived($organization, 'https://example.test/invitations/abc123')
        ->toMail(new AnonymousNotifiable());
}

test('the invitation email keeps its subject and accept link', function (): void {
    $mail = invitationMailFor('Acme Studio');

    expect($mail->subject)->toBe("You've been invited to join Acme Studio")
        ->and($mail->viewData['url'])->toBe('https://example.test/invitations/abc123');
});

test('the invitation email shows the organization and the expiry', function (): void {
    $html = (string) invitationMailFor('Acme Studio')->render();

    expect($html)
        ->toContain('Team invitation')
        ->toContain('Join Acme Studio on Chronos')
        ->toContain('invited to join Acme Studio on Chronos.')
        ->toContain('Accept invitation')
        ->toContain('https://example.test/invitations/abc123')
        ->toContain('This invitation link expires in 7 days, so accept it soon.')
        ->toContain('Button not working?');
});

test('the invitation email uses the configured expiry duration', function (): void {
    config(['invitations.expires_in_days' => 1]);

    $html = (string) invitationMailFor('Acme Studio')->render();

    expect($html)->toContain('expires in 1 day,');
});

test('the plain-text invitation email contains the accept link', function (): void {
    $mail = invitationMailFor('Acme Studio');
    $text = (string) app(Markdown::class)->renderText($mail->markdown, $mail->data());

    expect($text)
        ->toContain('Join Acme Studio on Chronos')
        ->toContain('https://example.test/invitations/abc123')
        ->not->toContain('<p');
});

test('the invitation email does not turn a markdown link in the organization name into a link', function (): void {
    $html = (string) invitationMailFor('[Click](https://evil.test)')->render();

    expect($html)
        ->toContain('[Click](https://evil.test)')
        ->not->toContain('href="https://evil.test"');
});

test('the invitation email escapes markup and attribute breakouts in the organization name', function (): void {
    $html = (string) invitationMailFor('Acme" style="color:red <b>bold</b>')->render();

    expect($html)
        ->toContain('&lt;b&gt;bold&lt;/b&gt;')
        ->not->toContain('<b>bold</b>')
        ->not->toMatch('/<[^>]*style="color:red/');
});

test('the invitation email keeps an ampersand in the organization name readable', function (): void {
    $mail = invitationMailFor('Smith & Sons');
    $text = (string) app(Markdown::class)->renderText($mail->markdown, $mail->data());

    expect($text)->toContain('Join Smith & Sons on Chronos');
});

test('the notification is only sent by mail', function (): void {
    $notification = new OrganizationInvitationReceived(Organization::factory()->make(), 'https://example.test/invitations/abc123');

    expect($notification->via(new AnonymousNotifiable()))->toBe(['mail']);
});

test('the notification is queued instead of sent synchronously', function (): void {
    $notification = new OrganizationInvitationReceived(Organization::factory()->make(), 'https://example.test/invitations/abc123');

    expect($notification)->toBeInstanceOf(ShouldQueue::class);
});
