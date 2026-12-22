<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\Screenshot;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

function screenshotOf(Organization $organization, User $member): Screenshot
{
    return $organization->run(function () use ($member): Screenshot {
        $entry = TimeEntry::factory()->forUser($member->id)->create();

        return Screenshot::factory()->forEntry($entry)->create()->load('timeEntry');
    });
}

test('team screencasts are visible inside the organization and hidden without a current organization', function (): void {
    $organization = Organization::factory()->create();
    $admin        = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);

    expect($organization->run(fn() => $admin->can('viewTeam', Screenshot::class)))->toBeTrue()
        ->and($admin->can('viewTeam', Screenshot::class))->toBeFalse();
});

test('an owner deletes their own screenshot inside the organization but not without a current organization', function (): void {
    $organization = Organization::factory()->create();
    $owner        = activeMemberOf($organization, DefaultOrganizationRoles::OWNER);
    $screenshot   = screenshotOf($organization, $owner);

    expect($organization->run(fn() => $owner->can('delete', $screenshot)))->toBeTrue()
        ->and($owner->can('delete', $screenshot))->toBeFalse();
});

test('an admin deletes a member screenshot inside the organization but not without a current organization', function (): void {
    $organization = Organization::factory()->create();
    $admin        = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $screenshot   = screenshotOf($organization, activeMemberOf($organization));

    expect($organization->run(fn() => $admin->can('delete', $screenshot)))->toBeTrue()
        ->and($admin->can('delete', $screenshot))->toBeFalse();
});

test('only a member of the organization uploads screenshots to it', function (): void {
    $organization = Organization::factory()->create();

    expect(activeMemberOf($organization)->can('upload', [Screenshot::class, $organization]))->toBeTrue()
        ->and(User::factory()->create()->can('upload', [Screenshot::class, $organization]))->toBeFalse();
});
