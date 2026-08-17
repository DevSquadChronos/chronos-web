<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;

test('an invitation reports its pending/accepted/expired state correctly', function () {
    $pending = OrganizationInvitation::factory()->create([
        'expires_at' => now()->addDay(),
    ]);

    expect($pending->isPending())->toBeTrue();
    expect($pending->isExpired())->toBeFalse();
    expect($pending->isAccepted())->toBeFalse();

    $expired = OrganizationInvitation::factory()->create([
        'expires_at' => now()->subDay(),
    ]);

    expect($expired->isPending())->toBeFalse();
    expect($expired->isExpired())->toBeTrue();

    $accepted = OrganizationInvitation::factory()->create([
        'expires_at'  => now()->addDay(),
        'accepted_at' => now(),
    ]);

    expect($accepted->isPending())->toBeFalse();
    expect($accepted->isAccepted())->toBeTrue();
});

test('an invitation belongs to an organization and an inviter', function () {
    $organization = Organization::factory()->create();
    $inviter      = User::factory()->create();

    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $organization->id,
        'invited_by'      => $inviter->id,
    ]);

    expect($invitation->organization->id)->toBe($organization->id);
    expect($invitation->inviter->id)->toBe($inviter->id);
});

test('generateToken produces a unique, non-empty token', function () {
    $a = OrganizationInvitation::generateToken();
    $b = OrganizationInvitation::generateToken();

    expect($a)->not->toBe('')->and($a)->not->toBe($b);
});
