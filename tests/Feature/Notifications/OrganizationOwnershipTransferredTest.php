<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Notifications\OrganizationOwnershipTransferred;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;

function ownershipTransferredMail(bool $isNewOwner, string $organizationName = 'Acme Studio', bool $previousOwnerDeletedAccount = false): MailMessage
{
    $organization = Organization::factory()->make(['name' => $organizationName, 'slug' => 'acme-studio']);

    return new OrganizationOwnershipTransferred($organization, 'Paula Previous', 'Nina New', $isNewOwner, $previousOwnerDeletedAccount)
        ->toMail(new AnonymousNotifiable());
}

test('the new owner is told they now own the organization and who handed it over', function (): void {
    $mail = ownershipTransferredMail(isNewOwner: true);
    $html = (string) $mail->render();

    expect($mail->subject)->toBe("You're now the owner of Acme Studio")
        ->and($mail->viewData['url'])->toBe(route('dashboard.index', ['organization' => 'acme-studio']))
        ->and($html)
        ->toContain('Paula Previous')
        ->toContain('You are now the owner of Acme Studio')
        ->toContain('transferred ownership of Acme Studio to you')
        ->not->toContain('deleted their Chronos account');
});

test('the new owner is told the previous owner deleted their account when ownership came from an account deletion', function (): void {
    $mail = ownershipTransferredMail(isNewOwner: true, previousOwnerDeletedAccount: true);
    $html = (string) $mail->render();

    expect($mail->subject)->toBe("You're now the owner of Acme Studio")
        ->and($html)
        ->toContain('Paula Previous deleted their Chronos account and chose you as the new owner of Acme Studio')
        ->not->toContain('transferred ownership of Acme Studio to you');
});

test('the previous owner is told who received the organization and that they are now an admin', function (): void {
    $mail = ownershipTransferredMail(isNewOwner: false);
    $html = (string) $mail->render();

    expect($mail->subject)->toBe('You transferred ownership of Acme Studio')
        ->and($html)
        ->toContain('Nina New')
        ->toContain('You are now an Admin of Acme Studio');
});

test('the ownership email escapes markup in the organization name', function (): void {
    $html = (string) ownershipTransferredMail(true, 'Acme <script>alert(1)</script>')->render();

    expect($html)
        ->toContain('&lt;script&gt;')
        ->not->toContain('<script>alert(1)</script>');
});

test('the ownership notification is queued and only sent by mail', function (): void {
    $notification = new OrganizationOwnershipTransferred(
        Organization::factory()->make(),
        'Paula Previous',
        'Nina New',
        true,
    );

    expect($notification)->toBeInstanceOf(ShouldQueue::class)
        ->and($notification->via(new AnonymousNotifiable()))->toBe(['mail']);
});
