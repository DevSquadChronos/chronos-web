<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;

function organizationTasksUrl(Organization | string $organization): string
{
    $slug = $organization instanceof Organization ? $organization->slug : $organization;

    return "/api/organizations/{$slug}/tasks";
}

function activeMemberOf(Organization $organization, string $role = DefaultOrganizationRoles::MEMBER): User
{
    $user = User::factory()->create();

    $organization->users()->attach($user, ['role' => $role]);

    return $user;
}

function joinProject(Project $project, User $user): void
{
    DB::table('project_user')->insert([
        'project_id' => $project->id,
        'user_id'    => $user->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

test('every task in the projects the caller belongs to is returned, whoever it is assigned to', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $colleague    = activeMemberOf($organization);

    $organization->run(function () use ($member, $colleague) {
        $project = Project::factory()->create(['name' => 'Mobile App']);

        joinProject($project, $member);

        Task::factory()->assignedTo($member)->create(['project_id' => $project->id, 'title' => 'Offline sync']);
        Task::factory()->assignedTo($colleague)->create(['project_id' => $project->id, 'title' => 'Retry queue']);
        Task::factory()->create(['project_id' => $project->id, 'title' => 'Unassigned work']);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

    $response->assertOk();
    $response->assertJsonCount(3, 'tasks');
    expect($response->json('tasks.*.title'))->toBe(['Offline sync', 'Retry queue', 'Unassigned work']);
    expect($response->json('tasks.*.project.name'))->toBe(['Mobile App', 'Mobile App', 'Mobile App']);
});

test('tasks in a project the caller does not belong to are excluded, even when assigned to them', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member) {
        $joined  = Project::factory()->create(['name' => 'Mobile App']);
        $outside = Project::factory()->create(['name' => 'Atlas Core']);

        joinProject($joined, $member);

        Task::factory()->create(['project_id' => $joined->id, 'title' => 'Offline sync']);
        Task::factory()->assignedTo($member)->create(['project_id' => $outside->id, 'title' => 'Token refresh']);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

    $response->assertOk();
    $response->assertJsonCount(1, 'tasks');
    $response->assertJsonPath('tasks.0.title', 'Offline sync');
});

test('tasks in an archived project are excluded', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member) {
        $live     = Project::factory()->create(['name' => 'Mobile App']);
        $archived = Project::factory()->archived()->create(['name' => 'Legacy Portal']);

        joinProject($live, $member);
        joinProject($archived, $member);

        Task::factory()->create(['project_id' => $live->id, 'title' => 'Offline sync']);
        Task::factory()->create(['project_id' => $archived->id, 'title' => 'Decommission']);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

    $response->assertOk();
    $response->assertJsonCount(1, 'tasks');
    $response->assertJsonPath('tasks.0.title', 'Offline sync');
});

test('tasks are ordered by project name then task title', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member) {
        $mobile = Project::factory()->create(['name' => 'Mobile App']);
        $atlas  = Project::factory()->create(['name' => 'Atlas Core']);

        joinProject($mobile, $member);
        joinProject($atlas, $member);

        Task::factory()->create(['project_id' => $mobile->id, 'title' => 'Retry queue']);
        Task::factory()->create(['project_id' => $mobile->id, 'title' => 'Offline sync']);
        Task::factory()->create(['project_id' => $atlas->id, 'title' => 'Token refresh']);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

    $response->assertOk();
    expect($response->json('tasks.*.title'))->toBe(['Token refresh', 'Offline sync', 'Retry queue']);
    expect($response->json('tasks.*.project.name'))->toBe(['Atlas Core', 'Mobile App', 'Mobile App']);
});

test('a task exposes only its id, title and project', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $colleague    = activeMemberOf($organization);

    [$taskId, $projectId] = $organization->run(function () use ($member, $colleague) {
        $project = Project::factory()->create(['name' => 'Mobile App']);

        joinProject($project, $member);

        $task = Task::factory()->assignedTo($colleague)->create([
            'project_id'     => $project->id,
            'title'          => 'Offline sync',
            'description'    => 'Sensitive internal notes',
            'jira_issue_id'  => '10001',
            'jira_issue_key' => 'DTT-1',
        ]);

        return [$task->id, $project->id];
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

    $response->assertOk();
    $response->assertExactJson([
        'tasks' => [
            [
                'id'      => $taskId,
                'title'   => 'Offline sync',
                'project' => ['id' => $projectId, 'name' => 'Mobile App'],
            ],
        ],
    ]);
});

test('a member who belongs to no project receives an empty list', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () {
        $project = Project::factory()->create(['name' => 'Mobile App']);

        Task::factory()->create(['project_id' => $project->id, 'title' => 'Offline sync']);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

    $response->assertOk();
    $response->assertExactJson(['tasks' => []]);
});

test('a member of another organization is refused', function () {
    $organization = Organization::factory()->create();
    $outsider     = activeMemberOf(Organization::factory()->create());

    $organization->run(function () use ($outsider) {
        $project = Project::factory()->create(['name' => 'Mobile App']);

        joinProject($project, $outsider);

        Task::factory()->assignedTo($outsider)->create(['project_id' => $project->id]);
    });

    $response = $this->withHeaders(tokenHeaderFor($outsider))->getJson(organizationTasksUrl($organization));

    $response->assertStatus(404);
});

test('a deactivated member is refused', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl($organization));

    $response->assertStatus(404);
});

test('an unknown organization slug is refused', function () {
    $member = activeMemberOf(Organization::factory()->create());

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(organizationTasksUrl('not-a-real-slug'));

    $response->assertStatus(404);
});

test('an unauthenticated request is refused before the organization is resolved', function () {
    $organization = Organization::factory()->create();

    $response = $this->getJson(organizationTasksUrl($organization));

    $response->assertStatus(401);
});

test('a non-member and an unknown slug are indistinguishable', function () {
    $organization = Organization::factory()->create();
    $outsider     = activeMemberOf(Organization::factory()->create());

    $nonMember = $this->withHeaders(tokenHeaderFor($outsider))->getJson(organizationTasksUrl($organization));
    $unknown   = $this->withHeaders(tokenHeaderFor($outsider))->getJson(organizationTasksUrl('not-a-real-slug'));

    expect($nonMember->status())->toBe($unknown->status());
    expect($nonMember->json('message'))->toBe($unknown->json('message'));
    expect($unknown->getContent())->not->toContain('not-a-real-slug');
    expect($unknown->getContent())->not->toContain('No query results');
});

test('a refused request never queries the tenant tasks table', function () {
    $organization = Organization::factory()->create();
    $outsider     = activeMemberOf(Organization::factory()->create());

    $organization->run(function () use ($outsider) {
        $project = Project::factory()->create(['name' => 'Mobile App']);

        joinProject($project, $outsider);

        Task::factory()->assignedTo($outsider)->create(['project_id' => $project->id]);
    });

    $queries = capturedQueries(function () use ($outsider, $organization) {
        $this->withHeaders(tokenHeaderFor($outsider))
            ->getJson(organizationTasksUrl($organization))
            ->assertStatus(404);
    });

    expect(queriesTouching($queries, 'tasks'))->toBe(0);
});
