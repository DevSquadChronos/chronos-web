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

    $response->assertJsonPath('meta.per_page', 200)->assertJsonPath('meta.next_cursor', null)
        ->assertJsonMissingPath('meta.current_page')->assertJsonMissingPath('meta.total')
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

    expect($this->withToken($key)->getJson(route('api.external.tasks.index', ['project_id' => $one->id]))->json('data'))->toHaveCount(2)
        ->and($this->withToken($key)->getJson(route('api.external.tasks.index', ['project_id' => $two->id]))->json('data'))->toHaveCount(1)
        ->and($this->withToken($key)->getJson(route('api.external.tasks.index', ['modified_since' => '2026-10-15T00:00:00.000Z']))->json('data.*.id'))->not->toContain($old->id)
        ->and($this->withToken($key)->getJson(route('api.external.tasks.index', ['modified_since' => '2026-09-01T00:00:00Z']))->json('data'))->toHaveCount(3);
});

test('a foreign project, a malformed instant, an out of range limit or a non-string cursor is refused', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $otherOwner = User::factory()->withOrganization()->create();
    $other      = $otherOwner->currentOrganization;

    $foreign = $other->run(fn() => Project::factory()->create());

    $this->withToken($key)->getJson(route('api.external.tasks.index', ['project_id' => $foreign->id]))->assertUnprocessable()->assertJsonValidationErrors('project_id');
    $this->withToken($key)->getJson(route('api.external.tasks.index', ['modified_since' => 'yesterday']))->assertUnprocessable()->assertJsonValidationErrors('modified_since');
    $this->withToken($key)->getJson(route('api.external.tasks.index', ['limit' => 201]))->assertUnprocessable()->assertJsonValidationErrors('limit');
    $this->withToken($key)->getJson(route('api.external.tasks.index', ['limit' => 0]))->assertUnprocessable()->assertJsonValidationErrors('limit');
    $this->withToken($key)->getJson(route('api.external.tasks.index', ['cursor' => ['x']]))->assertUnprocessable()->assertJsonValidationErrors('cursor');
});

test('another organization tasks never appear', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $otherOwner = User::factory()->withOrganization()->create();
    $other      = $otherOwner->currentOrganization;

    $other->run(fn() => Task::factory()->create(['project_id' => Project::factory()->create()->id]));

    $this->withToken($key)->getJson(route('api.external.tasks.index'))->assertOk()->assertJsonPath('data', []);
});

test('a task deleted between two pages does not skip the next one', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $ids = $organization->run(fn() => Task::factory()->count(5)->create()->modelKeys());

    $first = $this->withToken($key)->getJson(route('api.external.tasks.index', ['limit' => 2]))->assertOk();

    $organization->run(fn() => Task::query()->whereKey($ids[0])->delete());

    $read   = $first->json('data.*.id');
    $cursor = $first->json('meta.next_cursor');

    while ($cursor !== null) {
        $page   = $this->withToken($key)->getJson(route('api.external.tasks.index', ['limit' => 2, 'cursor' => $cursor]))->assertOk();
        $read   = [...$read, ...$page->json('data.*.id')];
        $cursor = $page->json('meta.next_cursor');
    }

    expect($read)->toBe($ids);
});

test('the last page has no next cursor', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $this->withToken($key)->getJson(route('api.external.tasks.index'))->assertOk()
        ->assertJsonPath('data', [])->assertJsonPath('meta.next_cursor', null);

    $organization->run(fn() => Task::factory()->count(2)->create());

    $this->withToken($key)->getJson(route('api.external.tasks.index', ['limit' => 2]))->assertOk()
        ->assertJsonCount(2, 'data')->assertJsonPath('meta.next_cursor', null);
});

test('filters and limit hold across cursor pages', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    [$project, $expected] = $organization->run(function () {
        $project = Project::factory()->create();
        $tasks   = Task::factory()->count(2)->create(['project_id' => $project->id]);

        Task::factory()->create(['project_id' => Project::factory()->create()->id]);

        return [$project, $tasks->modelKeys()];
    });

    $first = $this->withToken($key)->getJson(route('api.external.tasks.index', ['project_id' => $project->id, 'limit' => 1]))->assertOk()->assertJsonCount(1, 'data');

    expect($first->json('links.next'))->toContain('project_id=' . $project->id)->toContain('limit=1');

    $second = $this->withToken($key)->getJson(route('api.external.tasks.index', ['project_id' => $project->id, 'limit' => 1, 'cursor' => $first->json('meta.next_cursor')]))
        ->assertOk()->assertJsonCount(1, 'data');

    expect([...$first->json('data.*.id'), ...$second->json('data.*.id')])->toBe($expected)
        ->and($second->json('meta.next_cursor'))->toBeNull();
});
