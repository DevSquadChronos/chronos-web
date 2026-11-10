<?php

declare(strict_types = 1);

use App\Models\OrganizationApiKey;
use App\Models\Project;
use App\Models\User;

function externalApiContext(): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    return [$organization, $key];
}

test('a project is created in the key organization and returned in the list shape', function (): void {
    [$organization, $key] = externalApiContext();

    $response = $this->withToken($key)
        ->postJson(route('api.external.projects.store'), ['name' => 'Apollo', 'description' => 'Moon landing'])
        ->assertCreated();

    $project = $organization->run(fn() => Project::query()->where('name', 'Apollo')->sole());

    $response->assertExactJson(['data' => ['id' => $project->id, 'name' => 'Apollo', 'slug' => null, 'archived' => false, 'jira_keys' => []]]);
    expect($project->description)->toBe('Moon landing')
        ->and($project->organization_id)->toBe($organization->getTenantKey());
});

test('the description is optional', function (): void {
    [$organization, $key] = externalApiContext();

    $this->withToken($key)->postJson(route('api.external.projects.store'), ['name' => 'Apollo'])->assertCreated();

    expect($organization->run(fn() => Project::query()->sole()->description))->toBeNull();
});

test('a duplicate name in the same organization is rejected', function (): void {
    [$organization, $key] = externalApiContext();

    $organization->run(fn() => Project::factory()->create(['name' => 'Apollo']));

    $this->withToken($key)->postJson(route('api.external.projects.store'), ['name' => 'Apollo'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name');

    expect($organization->run(fn() => Project::query()->count()))->toBe(1);
});

test('the same name is allowed in another organization', function (): void {
    [, $key]             = externalApiContext();
    [$otherOrganization] = externalApiContext();

    $otherOrganization->run(fn() => Project::factory()->create(['name' => 'Apollo']));

    $this->withToken($key)->postJson(route('api.external.projects.store'), ['name' => 'Apollo'])->assertCreated();
});

test('invalid payloads are rejected', function (array $payload, string $field): void {
    [, $key] = externalApiContext();

    $this->withToken($key)->postJson(route('api.external.projects.store'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'missing name'     => [[], 'name'],
    'name too long'    => [['name' => str_repeat('a', 256)], 'name'],
    'description long' => [['name' => 'Apollo', 'description' => str_repeat('a', 1001)], 'description'],
]);

test('a request without a valid key is unauthenticated', function (): void {
    $this->postJson(route('api.external.projects.store'), ['name' => 'Apollo'])->assertUnauthorized();
});
