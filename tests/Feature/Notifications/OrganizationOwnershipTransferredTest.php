<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\User;
use App\Notifications\OrganizationOwnershipTransferred;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;

function ownershipTransferredMail(bool $isNewOwner, string $organizationName = 'Acme Studio'): MailMessage
{
    $organization  = Organization::factory()->make(['name' => $organizationName, 'slug' => 'acme-studio']);
    $previousOwner = User::factory()->make(['name' => 'Paula Previous']);
    $newOwner      = User::factory()->make(['name' => 'Nina New']);

    return new OrganizationOwnershipTransferred($organization, $previousOwner, $newOwner, $isNewOwner)
        ->toMail(new AnonymousNotifiable());
}

test('the new owner is told they now own the organization and who handed it over', function (): void {
    $mail = ownershipTransferredMail(isNewOwner: true);
    $html = (string) $mail->render();

    expect($mail->subject)->toBe("You're now the owner of Acme Studio")
        ->and($mail->viewData['url'])->toBe(route('dashboard.landing', ['organization' => 'acme-studio']))
        ->and($html)
        ->toContain('Paula Previous')
        ->toContain('You are now the owner of Acme Studio');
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
        User::factory()->make(),
        User::factory()->make(),
        true,
    );

    expect($notification)->toBeInstanceOf(ShouldQueue::class)
        ->and($notification->via(new AnonymousNotifiable()))->toBe(['mail']);
});
