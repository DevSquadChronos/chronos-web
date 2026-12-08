<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\User;

test('desktop goal requires authentication and an existing organization', function (): void {
    $organization = Organization::factory()->create();
    $user         = activeMemberOf($organization);

    $this->getJson("/api/organizations/{$organization->slug}/target-hours/daily-goal")->assertUnauthorized();
    $this->withHeaders(tokenHeaderFor($user))->getJson('/api/organizations/not-a-workspace/target-hours/daily-goal')->assertNotFound();
});

test('desktop refuses outsiders and deactivated members without a goal', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $outsider     = User::factory()->create();
    $url          = "/api/organizations/{$organization->slug}/target-hours/daily-goal";

    $this->withHeaders(tokenHeaderFor($outsider))->getJson($url)->assertForbidden()->assertDontSee('dailyGoal');
    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);
    $this->withHeaders(tokenHeaderFor($member))->getJson($url)->assertForbidden()->assertDontSee('dailyGoal');
});

test('desktop goal for another organization does not use this organizations target', function (): void {
    $user          = User::factory()->withOrganization()->create();
    $otherOwner    = User::factory()->withOrganization()->create();
    $organizationA = $user->currentOrganization;
    $organizationB = $otherOwner->currentOrganization;
    $organizationB->users()->attach($user, ['role_id' => $organizationB->roleIdFor('member')]);

    $organizationA->users()->updateExistingPivot($user->id, ['default_target_minutes' => 360]);
    $this->withHeaders(tokenHeaderFor($user))->getJson("/api/organizations/{$organizationB->slug}/target-hours/daily-goal")
        ->assertOk()
        ->assertJsonPath('dailyGoal.goalSecondsNumerator', 28800);
});
