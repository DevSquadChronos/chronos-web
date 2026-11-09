<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Notifications\OrganizationInvitationReceived;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;

test('the invitation email links to the accept URL and names the organization', function (): void {
    $organization = Organization::factory()->make(['name' => 'Acme Inc']);

    $mail = (new OrganizationInvitationReceived($organization, 'https://example.test/invitations/abc123'))
        ->toMail(new AnonymousNotifiable());

    expect($mail->subject)->toContain('Acme Inc')
        ->and($mail->actionUrl)->toBe('https://example.test/invitations/abc123');
});

test('the notification is only sent by mail', function (): void {
    $organization = Organization::factory()->make();

    $notification = new OrganizationInvitationReceived($organization, 'https://example.test/invitations/abc123');

    expect($notification->via(new AnonymousNotifiable()))->toBe(['mail']);
});

test('the notification is queued instead of sent synchronously', function (): void {
    $organization = Organization::factory()->make();

    $notification = new OrganizationInvitationReceived($organization, 'https://example.test/invitations/abc123');

    expect($notification)->toBeInstanceOf(ShouldQueue::class);
});
