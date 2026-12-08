<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Gate;

test('an invitation without a current organization is not found', function (string $ability): void {
    $organization = Organization::factory()->create();
    $admin        = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $invitation   = $organization->run(fn() => OrganizationInvitation::factory()->create());

    expect(Gate::forUser($admin)->inspect($ability, $invitation)->status())->toBe(404);
})->with(['delete', 'resend']);

test('an invitation of another organization is not found', function (string $ability): void {
    $organization = Organization::factory()->create();
    $admin        = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $foreign      = Organization::factory()->create()->run(fn() => OrganizationInvitation::factory()->create());

    $response = $organization->run(fn() => Gate::forUser($admin)->inspect($ability, $foreign));

    expect($response->status())->toBe(404);
})->with(['delete', 'resend']);

test('an invitation is forbidden without ManageMembers', function (string $ability): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $invitation   = $organization->run(fn() => OrganizationInvitation::factory()->create());

    $response = $organization->run(fn() => Gate::forUser($member)->inspect($ability, $invitation));

    expect($response->denied())->toBeTrue()
        ->and($response->status())->toBeNull();
})->with(['delete', 'resend']);

test('an invitation of the current organization is allowed with ManageMembers', function (string $ability): void {
    $organization = Organization::factory()->create();
    $admin        = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $invitation   = $organization->run(fn() => OrganizationInvitation::factory()->create());

    expect($organization->run(fn() => Gate::forUser($admin)->inspect($ability, $invitation)->allowed()))->toBeTrue();
})->with(['delete', 'resend']);
