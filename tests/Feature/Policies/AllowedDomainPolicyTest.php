<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\OrganizationAllowedDomain;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Gate;

test('removing a domain without a current organization is not found', function (): void {
    $organization = Organization::factory()->create();
    $admin        = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $domain       = $organization->run(fn() => OrganizationAllowedDomain::factory()->create());

    expect(Gate::forUser($admin)->inspect('delete', $domain)->status())->toBe(404);
});

test('removing a domain of another organization is not found', function (): void {
    $organization = Organization::factory()->create();
    $admin        = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $foreign      = Organization::factory()->create()->run(fn() => OrganizationAllowedDomain::factory()->create());

    $response = $organization->run(fn() => Gate::forUser($admin)->inspect('delete', $foreign));

    expect($response->status())->toBe(404);
});

test('removing a domain without ManageMembers is forbidden', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $domain       = $organization->run(fn() => OrganizationAllowedDomain::factory()->create());

    $response = $organization->run(fn() => Gate::forUser($member)->inspect('delete', $domain));

    expect($response->denied())->toBeTrue()
        ->and($response->status())->toBeNull();
});

test('removing a domain of the current organization with ManageMembers is allowed', function (): void {
    $organization = Organization::factory()->create();
    $admin        = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $domain       = $organization->run(fn() => OrganizationAllowedDomain::factory()->create());

    expect($organization->run(fn() => Gate::forUser($admin)->inspect('delete', $domain)->allowed()))->toBeTrue();
});
