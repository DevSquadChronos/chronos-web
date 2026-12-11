<?php

declare(strict_types = 1);

use App\Models\OrganizationUser;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('a member has a separate default in each organization', function (): void {
    $ownerA        = User::factory()->withOrganization()->create();
    $ownerB        = User::factory()->withOrganization()->create();
    $organizationA = $ownerA->currentOrganization;
    $organizationB = $ownerB->currentOrganization;
    $organizationB->users()->attach($ownerA, ['role_id' => $organizationB->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($ownerA)->put(route('targetHours.default.update', ['organization' => $organizationA->slug]), ['default_target_minutes' => 420])->assertSessionHasNoErrors();

    expect(OrganizationUser::query()->forMember($organizationA, $ownerA)->firstOrFail()->default_target_minutes)->toBe(420)
        ->and(OrganizationUser::query()->forMember($organizationB, $ownerA)->firstOrFail()->default_target_minutes)->toBeNull();

    actingAs($ownerA)->get(route('targetHours.edit', ['organization' => $organizationB->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('defaultTargetMinutes', 480));
});

test('an inactive member cannot read or change their target', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    actingAs($member)->get(route('targetHours.edit', ['organization' => $organization->slug]))->assertRedirect();
    actingAs($member)->put(route('targetHours.default.update', ['organization' => $organization->slug]), ['default_target_minutes' => 420])->assertRedirect();
    actingAs($member)->delete(route('targetHours.default.destroy', ['organization' => $organization->slug]))->assertRedirect();

    expect(OrganizationUser::query()->forMember($organization, $member)->firstOrFail()->default_target_minutes)->toBeNull();
});
