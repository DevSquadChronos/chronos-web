<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Notifications\OrganizationInvitationReceived;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\AnonymousNotifiable;

function invitationToOrganization(string $organizationName): OrganizationInvitation
{
    $inviter      = User::factory()->create(['name' => 'Rafael Lima', 'email' => 'rafael@acmestudio.com']);
    $organization = Organization::factory()->create(['name' => $organizationName]);

    return $organization->run(fn(): OrganizationInvitation => OrganizationInvitation::factory()->create([
        'invited_by' => $inviter->id,
        'role'       => DefaultOrganizationRoles::MEMBER,
    ]));
}

test('the invitation email keeps its subject and accept link', function (): void {
    $invitation = invitationToOrganization('Acme Studio');

    $mail = new OrganizationInvitationReceived($invitation, 'https://example.test/invitations/abc123')
        ->toMail(new AnonymousNotifiable());

    expect($mail->subject)->toBe("You've been invited to join Acme Studio")
        ->and($mail->viewData['url'])->toBe('https://example.test/invitations/abc123');
});

test('the invitation email shows the organization, role, inviter and expiry', function (): void {
    $invitation = invitationToOrganization('Acme Studio');

    $html = (string) new OrganizationInvitationReceived($invitation, 'https://example.test/invitations/abc123')
        ->toMail(new AnonymousNotifiable())
        ->render();

    expect($html)
        ->toContain('Rafael Lima invited you to track time with Acme Studio on Chronos.')
        ->toContain('Team invitation')
        ->toContain('Join Acme Studio on Chronos')
        ->toContain('>AS<')
        ->toContain('Developer')
        ->toContain('Rafael Lima (rafael@acmestudio.com)')
        ->toContain('in 7 days')
        ->toContain('Accept invitation')
        ->toContain('https://example.test/invitations/abc123')
        ->toContain('You received this invitation because Rafael Lima entered this address in Chronos.')
        ->not->toContain('>member<');
});

test('the invitation email uses the configured expiry duration', function (): void {
    config(['invitations.expires_in_days' => 1]);
    $invitation = invitationToOrganization('Acme Studio');

    $html = (string) new OrganizationInvitationReceived($invitation, 'https://example.test/invitations/abc123')
        ->toMail(new AnonymousNotifiable())
        ->render();

    expect($html)->toContain('in 1 day<');
});

test('the plain-text invitation email contains the details and accept link', function (): void {
    $invitation = invitationToOrganization('Acme Studio');

    $mail = new OrganizationInvitationReceived($invitation, 'https://example.test/invitations/abc123')
        ->toMail(new AnonymousNotifiable());
    $text = (string) app(Markdown::class)->renderText($mail->markdown, $mail->data());

    expect($text)
        ->toContain('Join Acme Studio on Chronos')
        ->toContain('Rafael Lima (rafael@acmestudio.com)')
        ->toContain('https://example.test/invitations/abc123')
        ->not->toContain('<td');
});

test('the invitation email does not turn a markdown link in the organization name into a link', function (): void {
    $invitation = invitationToOrganization('[Click](https://evil.test)');

    $html = (string) new OrganizationInvitationReceived($invitation, 'https://example.test/invitations/abc123')
        ->toMail(new AnonymousNotifiable())
        ->render();

    expect($html)
        ->toContain('[Click](https://evil.test)')
        ->not->toContain('href="https://evil.test"');
});

test('the invitation email escapes markup and attribute breakouts in the organization name', function (): void {
    $invitation = invitationToOrganization('Acme" style="color:red <b>bold</b>');

    $html = (string) new OrganizationInvitationReceived($invitation, 'https://example.test/invitations/abc123')
        ->toMail(new AnonymousNotifiable())
        ->render();

    expect($html)
        ->toContain('&lt;b&gt;bold&lt;/b&gt;')
        ->not->toContain('<b>bold</b>')
        ->not->toMatch('/<[^>]*style="color:red/');
});

test('the invitation email keeps an ampersand in the organization name readable', function (): void {
    $invitation = invitationToOrganization('Smith & Sons');

    $mail = new OrganizationInvitationReceived($invitation, 'https://example.test/invitations/abc123')
        ->toMail(new AnonymousNotifiable());
    $text = (string) app(Markdown::class)->renderText($mail->markdown, $mail->data());

    expect($text)->toContain('Join Smith & Sons on Chronos');
});

test('the notification is only sent by mail', function (): void {
    $invitation = invitationToOrganization('Acme Studio');

    $notification = new OrganizationInvitationReceived($invitation, 'https://example.test/invitations/abc123');

    expect($notification->via(new AnonymousNotifiable()))->toBe(['mail']);
});

test('the notification is queued instead of sent synchronously', function (): void {
    $invitation = invitationToOrganization('Acme Studio');

    $notification = new OrganizationInvitationReceived($invitation, 'https://example.test/invitations/abc123');

    expect($notification)->toBeInstanceOf(ShouldQueue::class);
});
