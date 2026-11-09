<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;

test('an invitation reports its pending/accepted/expired state correctly', function (): void {
    $pending = OrganizationInvitation::factory()->create([
        'expires_at' => now()->addDay(),
    ]);

    expect($pending->isPending())->toBeTrue()
        ->and($pending->isExpired())->toBeFalse()
        ->and($pending->isAccepted())->toBeFalse();

    $expired = OrganizationInvitation::factory()->create([
        'expires_at' => now()->subDay(),
    ]);

    expect($expired->isPending())->toBeFalse()
        ->and($expired->isExpired())->toBeTrue();

    $accepted = OrganizationInvitation::factory()->create([
        'expires_at'  => now()->addDay(),
        'accepted_at' => now(),
    ]);

    expect($accepted->isPending())->toBeFalse()
        ->and($accepted->isAccepted())->toBeTrue();
});

test('an invitation belongs to an organization and an inviter', function (): void {
    $organization = Organization::factory()->create();
    $inviter      = User::factory()->create();

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'invited_by'      => $inviter->id,
    ]);

    expect($invitation->organization->id)->toBe($organization->id)
        ->and($invitation->inviter->id)->toBe($inviter->id);
});

test('generateToken produces a unique, non-empty token', function (): void {
    $a = OrganizationInvitation::generateToken();
    $b = OrganizationInvitation::generateToken();

    expect($a)->not->toBeEmpty()->and($a)->not->toBe($b);
});

test('canBeResent is true when the invitation has never been sent again', function (): void {
    $invitation = OrganizationInvitation::factory()->create(['last_sent_at' => null]);

    expect($invitation->canBeResent())->toBeTrue();
});

test('canBeResent is false within 60 seconds of the last resend', function (): void {
    $invitation = OrganizationInvitation::factory()->create([
        'last_sent_at' => now()->subSeconds(30),
    ]);

    expect($invitation->canBeResent())->toBeFalse();
});

test('canBeResent is true again after 60 seconds have elapsed', function (): void {
    $invitation = OrganizationInvitation::factory()->create([
        'last_sent_at' => now()->subSeconds(61),
    ]);

    expect($invitation->canBeResent())->toBeTrue();
});
