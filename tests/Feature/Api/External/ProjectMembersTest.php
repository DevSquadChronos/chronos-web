<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\OrganizationApiKey;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** @return array{0: Organization, 1: string, 2: Project} */
function organizationWithApiKeyAndProject(): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    return [$organization, $key, $organization->run(fn() => Project::factory()->create())];
}

/** @return array<int, int> */
function projectMemberIds(Organization $organization, Project $project): array
{
    return $organization->run(fn() => DB::table('project_user')->where('project_id', $project->id)->orderBy('user_id')->pluck('user_id')->all());
}

test('active members are added to the project', function (): void {
    [$organization, $key, $project] = organizationWithApiKeyAndProject();
    $first                          = activeMemberOf($organization);
    $second                         = activeMemberOf($organization);

    $this->withToken($key)
        ->postJson(route('api.external.projects.members.store', $project->id), ['user_ids' => [$first->id, $second->id]])
        ->assertNoContent();

    expect(projectMemberIds($organization, $project))->toBe([$first->id, $second->id]);
});

test('adding a member twice keeps a single membership', function (): void {
    [$organization, $key, $project] = organizationWithApiKeyAndProject();
    $member                         = activeMemberOf($organization);

    attachToProject($organization, $project, $member);

    $this->withToken($key)
        ->postJson(route('api.external.projects.members.store', $project->id), ['user_ids' => [$member->id]])
        ->assertNoContent();

    expect(projectMemberIds($organization, $project))->toBe([$member->id]);
});

test('users outside the organization or deactivated are rejected and nobody is added', function (string $kind): void {
    [$organization, $key, $project] = organizationWithApiKeyAndProject();
    $valid                          = activeMemberOf($organization);
    $invalid                        = match ($kind) {
        'foreign'     => User::factory()->create(),
        'deactivated' => tap(activeMemberOf($organization), fn(User $user) => $organization->users()->updateExistingPivot($user->id, ['deactivated_at' => now()])),
    };

    $this->withToken($key)
        ->postJson(route('api.external.projects.members.store', $project->id), ['user_ids' => [$valid->id, $invalid->id]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('user_ids');

    expect(projectMemberIds($organization, $project))->toBeEmpty();
})->with(['foreign', 'deactivated']);

test('invalid member payloads are rejected', function (array $payload, string $field): void {
    [, $key, $project] = organizationWithApiKeyAndProject();

    $this->withToken($key)
        ->postJson(route('api.external.projects.members.store', $project->id), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'missing'     => [[], 'user_ids'],
    'empty'       => [['user_ids' => []], 'user_ids'],
    'not integer' => [['user_ids' => ['abc']], 'user_ids.0'],
    'duplicated'  => [['user_ids' => [1, 1]], 'user_ids.0'],
]);

test('a member is removed from the project and the others stay', function (): void {
    [$organization, $key, $project] = organizationWithApiKeyAndProject();
    $leaving                        = activeMemberOf($organization);
    $staying                        = activeMemberOf($organization);

    attachToProject($organization, $project, $leaving);
    attachToProject($organization, $project, $staying);

    $this->withToken($key)
        ->deleteJson(route('api.external.projects.members.destroy', [$project->id, $leaving->id]))
        ->assertNoContent();

    expect(projectMemberIds($organization, $project))->toBe([$staying->id]);
});

test('removing a user who is not a member is a no-op', function (): void {
    [$organization, $key, $project] = organizationWithApiKeyAndProject();

    $this->withToken($key)
        ->deleteJson(route('api.external.projects.members.destroy', [$project->id, activeMemberOf($organization)->id]))
        ->assertNoContent();
});

test('a project of another organization is not found', function (): void {
    [$organization, $key]                 = organizationWithApiKeyAndProject();
    [$otherOrganization, , $otherProject] = organizationWithApiKeyAndProject();
    $member                               = activeMemberOf($organization);

    $this->withToken($key)
        ->postJson(route('api.external.projects.members.store', $otherProject->id), ['user_ids' => [$member->id]])
        ->assertNotFound();

    $this->withToken($key)
        ->deleteJson(route('api.external.projects.members.destroy', [$otherProject->id, $member->id]))
        ->assertNotFound();

    expect(projectMemberIds($otherOrganization, $otherProject))->toBeEmpty();
});

test('member requests without a valid key are unauthenticated', function (): void {
    $this->postJson(route('api.external.projects.members.store', 1), ['user_ids' => [1]])->assertUnauthorized();
    $this->deleteJson(route('api.external.projects.members.destroy', [1, 1]))->assertUnauthorized();
});

test('the project members are listed ordered by id, deactivated ones flagged', function (): void {
    [$organization, $key, $project] = organizationWithApiKeyAndProject();
    $first                          = activeMemberOf($organization);
    $second                         = activeMemberOf($organization);
    $outsider                       = activeMemberOf($organization);

    attachToProject($organization, $project, $second);
    attachToProject($organization, $project, $first);
    $organization->users()->updateExistingPivot($second->id, ['deactivated_at' => now()]);

    $response = $this->withToken($key)->getJson(route('api.external.projects.members.index', $project->id))->assertOk();

    $response->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $first->id)
        ->assertJsonPath('data.0.active', true)
        ->assertJsonPath('data.1.id', $second->id)
        ->assertJsonPath('data.1.active', false);

    expect(array_keys($response->json('data.0')))->toBe(['id', 'name', 'email', 'timezone', 'deactivated_at', 'active', 'deleted_at'])
        ->and(collect($response->json('data'))->pluck('id'))->not->toContain($outsider->id);
});

test('a project without members lists nothing', function (): void {
    [, $key, $project] = organizationWithApiKeyAndProject();

    $this->withToken($key)->getJson(route('api.external.projects.members.index', $project->id))
        ->assertOk()
        ->assertExactJson(['data' => []]);
});

test('listing the members of another organization project is not found', function (): void {
    [, $key]            = organizationWithApiKeyAndProject();
    [, , $otherProject] = organizationWithApiKeyAndProject();

    $this->withToken($key)->getJson(route('api.external.projects.members.index', $otherProject->id))->assertNotFound();
});

test('listing members without a valid key is unauthenticated', function (): void {
    $this->getJson(route('api.external.projects.members.index', 1))->assertUnauthorized();
});
