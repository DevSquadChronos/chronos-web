<?php

declare(strict_types = 1);

use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\OrganizationApiKey;
use App\Models\Project;
use App\Models\User;

test('every project is listed regardless of membership, ordered by id', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    [$first, $second] = $organization->run(fn() => [
        Project::factory()->create(['name' => 'Zeta']),
        Project::factory()->archived()->create(['name' => 'Alpha']),
    ]);

    $response = $this->withToken($key)->getJson(route('api.external.projects.index'))->assertOk();

    $response->assertJsonPath('meta.current_page', 1)->assertJsonPath('meta.per_page', 200)->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0', ['id' => $first->id, 'name' => 'Zeta', 'slug' => null, 'archived' => false, 'jira_keys' => []])
        ->assertJsonPath('data.1.id', $second->id)
        ->assertJsonPath('data.1.archived', true);

    expect(array_keys($response->json('data.0')))->toBe(['id', 'name', 'slug', 'archived', 'jira_keys']);
});

test('jira keys of every linked Jira project are listed sorted', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $project = $organization->run(function () {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->create();

        JiraProject::factory()->for($connection)->linkedTo($project)->create(['key' => 'CHRX']);
        JiraProject::factory()->for($connection)->linkedTo($project)->create(['key' => 'CHR']);
        JiraProject::factory()->for($connection)->create(['key' => 'OTHER']);

        return $project;
    });

    $this->withToken($key)->getJson(route('api.external.projects.index'))->assertJsonPath('data.0.id', $project->id)->assertJsonPath('data.0.jira_keys', ['CHR', 'CHRX']);
});

test('search matches the name and archived projects can be left out', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $organization->run(function (): void {
        Project::factory()->create(['name' => 'Chronos Redesign', 'description' => 'unrelated']);
        Project::factory()->create(['name' => 'Billing', 'description' => 'chronos in the description']);
        Project::factory()->archived()->create(['name' => 'Old Chronos']);
    });

    expect($this->withToken($key)->getJson(route('api.external.projects.index', ['search' => 'chronos']))->json('data.*.name'))->toBe(['Chronos Redesign', 'Old Chronos'])
        ->and($this->withToken($key)->getJson(route('api.external.projects.index', ['search' => 'chronos', 'include_archived' => 'false']))->json('data.*.name'))->toBe(['Chronos Redesign']);
});

test('another organization projects never appear', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $otherOwner = User::factory()->withOrganization()->create();
    $other      = $otherOwner->currentOrganization;

    $other->run(fn() => Project::factory()->create(['name' => 'Foreign']));

    $this->withToken($key)->getJson(route('api.external.projects.index'))->assertJsonPath('meta.total', 0);
});
