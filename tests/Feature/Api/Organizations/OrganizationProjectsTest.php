<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;

function organizationProjectsUrl(Organization | string $organization): string
{
    $slug = $organization instanceof Organization ? $organization->slug : $organization;

    return "/api/organizations/{$slug}/projects";
}

test('it lists the live projects the caller belongs to by name', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    [$zeta, $alpha] = $organization->run(fn() => [
        Project::factory()->create(['name' => 'Zeta']),
        Project::factory()->create(['name' => 'Alpha']),
    ]);

    attachToProject($organization, $zeta, $member);
    attachToProject($organization, $alpha, $member);

    $organization->run(fn() => Task::factory()->create(['project_id' => $zeta->id]));

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationProjectsUrl($organization));

    $response->assertOk();
    $response->assertExactJson(['projects' => [
        ['id' => $alpha->id, 'name' => 'Alpha'],
        ['id' => $zeta->id, 'name' => 'Zeta'],
    ]]);
});

test('archived projects and projects the caller is not on are left out', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    [$live, $archived] = $organization->run(fn() => [
        Project::factory()->create(['name' => 'Live']),
        Project::factory()->archived()->create(['name' => 'Archived']),
        Project::factory()->create(['name' => 'Not joined']),
    ]);

    attachToProject($organization, $live, $member);
    attachToProject($organization, $archived, $member);

    $this->withHeaders(tokenHeaderFor($member))->getJson(organizationProjectsUrl($organization))
        ->assertOk()
        ->assertExactJson(['projects' => [['id' => $live->id, 'name' => 'Live']]]);
});

test('a member without projects gets an empty list', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(fn() => Project::factory()->create());

    $this->withHeaders(tokenHeaderFor($member))->getJson(organizationProjectsUrl($organization))
        ->assertOk()
        ->assertExactJson(['projects' => []]);
});

test('a deactivated member is forbidden', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    $this->withHeaders(tokenHeaderFor($member))->getJson(organizationProjectsUrl($organization))->assertForbidden();
});

test('an unauthenticated request is refused', function (): void {
    $organization = Organization::factory()->create();

    $this->getJson(organizationProjectsUrl($organization))->assertUnauthorized();
});

test('an unknown organization slug is not found', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))->getJson(organizationProjectsUrl('not-a-real-slug'))->assertNotFound();
});
