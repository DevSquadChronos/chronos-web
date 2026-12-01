<?php

declare(strict_types = 1);

use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\JiraTask;
use App\Models\OrganizationApiKey;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;

test('tasks are listed in the envelope ordered by id', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $this->travelTo(Carbon\CarbonImmutable::parse('2026-11-04 10:00:00.123456', 'UTC'));

    [$project, $task] = $organization->run(function () {
        $project = Project::factory()->create();

        return [$project, Task::factory()->create(['project_id' => $project->id, 'title' => 'Fix login', 'is_ad_hoc' => false])];
    });

    $response = $this->withToken($key)->getJson(route('api.external.tasks.index'))->assertOk();

    $response->assertJsonPath('meta.current_page', 1)->assertJsonPath('meta.per_page', 200)->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0', [
            'id'         => $task->id,
            'project_id' => $project->id,
            'name'       => 'Fix login',
            'jira_key'   => null,
            'status'     => null,
            'active'     => true,
            'is_ad_hoc'  => false,
            'updated_at' => '2026-11-04T10:00:00.000Z',
        ]);

    expect(array_keys($response->json('data.0')))->toBe(['id', 'project_id', 'name', 'jira_key', 'status', 'active', 'is_ad_hoc', 'updated_at']);
});

test('a task is active while its project is not archived', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $organization->run(function (): void {
        Task::factory()->create(['project_id' => Project::factory()->create()->id, 'title' => 'Live']);
        Task::factory()->create(['project_id' => Project::factory()->archived()->create()->id, 'title' => 'Parked']);
    });

    expect($this->withToken($key)->getJson(route('api.external.tasks.index'))->json('data.*.active'))->toBe([true, false]);
});

test('ad hoc and Jira tasks are flagged and only Jira tasks carry a key', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $organization->run(function (): void {
        $project  = Project::factory()->create();
        $jira     = JiraProject::factory()->for(JiraConnection::factory()->create())->create(['key' => 'CHR']);
        $jiraTask = JiraTask::factory()->for($jira)->create(['key' => 'CHR-14']);

        Task::factory()->adHoc()->create(['project_id' => $project->id]);
        Task::factory()->fromJira($jiraTask)->create(['project_id' => $project->id]);
    });

    $data = $this->withToken($key)->getJson(route('api.external.tasks.index'))->json('data');

    expect($data[0]['is_ad_hoc'])->toBeTrue()->and($data[0]['jira_key'])->toBeNull()
        ->and($data[1]['jira_key'])->toBe('CHR-14');
});

test('tasks filter by project and by modification time', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    [$one, $two, $old] = $organization->run(function () {
        $one = Project::factory()->create();
        $two = Project::factory()->create();
        $old = Task::factory()->create(['project_id' => $one->id]);

        Task::query()->whereKey($old->id)->update(['updated_at' => '2026-10-01 00:00:00']);
        Task::factory()->create(['project_id' => $one->id]);
        Task::factory()->create(['project_id' => $two->id]);

        return [$one, $two, $old];
    });

    expect($this->withToken($key)->getJson(route('api.external.tasks.index', ['project_id' => $one->id]))->json('meta.total'))->toBe(2)
        ->and($this->withToken($key)->getJson(route('api.external.tasks.index', ['project_id' => $two->id]))->json('meta.total'))->toBe(1)
        ->and($this->withToken($key)->getJson(route('api.external.tasks.index', ['modified_since' => '2026-10-15T00:00:00.000Z']))->json('data.*.id'))->not->toContain($old->id)
        ->and($this->withToken($key)->getJson(route('api.external.tasks.index', ['modified_since' => '2026-09-01T00:00:00Z']))->json('meta.total'))->toBe(3);
});

test('a project of another organization or a malformed instant is refused', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $otherOwner = User::factory()->withOrganization()->create();
    $other      = $otherOwner->currentOrganization;

    $foreign = $other->run(fn() => Project::factory()->create());

    $this->withToken($key)->getJson(route('api.external.tasks.index', ['project_id' => $foreign->id]))->assertUnprocessable()->assertJsonValidationErrors('project_id');
    $this->withToken($key)->getJson(route('api.external.tasks.index', ['modified_since' => 'yesterday']))->assertUnprocessable()->assertJsonValidationErrors('modified_since');
});

test('another organization tasks never appear', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $otherOwner = User::factory()->withOrganization()->create();
    $other      = $otherOwner->currentOrganization;

    $other->run(fn() => Task::factory()->create(['project_id' => Project::factory()->create()->id]));

    $this->withToken($key)->getJson(route('api.external.tasks.index'))->assertJsonPath('meta.total', 0);
});
