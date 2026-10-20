<?php

declare(strict_types = 1);

use App\Http\Requests\TimeEntries\ShowDayRequest;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

test('a one-off task can no longer be named while creating an entry', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project, [
            'task_id'        => null,
            'new_task_title' => 'Unplanned client call',
        ]))
        ->assertSessionHasErrors('task_id');

    $organization->run(function () {
        expect(Task::query()->count())->toBe(0)
            ->and(TimeEntry::query()->count())->toBe(0);
    });
});

test('a one-off task name sent alongside an existing task is ignored', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $task = $organization->run(fn() => Task::factory()->create(['project_id' => $project->id]));

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project, [
            'task_id'        => $task->id,
            'new_task_title' => 'Unplanned client call',
        ]))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($task) {
        expect(Task::query()->count())->toBe(1)
            ->and(TimeEntry::query()->sole()->task_id)->toBe($task->id);
    });
});

test('a one-off task is not offered as a selectable task', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $adHoc = $organization->run(fn() => Task::factory()->adHoc()->create(['project_id' => $project->id]));

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, [
            'task_id' => $adHoc->id,
        ]))
        ->assertSessionHasErrors('task_id');
});

test('changing the project discards the orphaned one-off task', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $other = $organization->run(function () use ($member): Project {
        $other = Project::factory()->create(['name' => 'Another project']);

        DB::table('project_user')->insert([
            'organization_id' => $other->organization_id,
            'project_id'      => $other->id,
            'user_id'         => $member->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return $other;
    });

    $adHoc = $organization->run(fn() => Task::factory()->adHoc()->create(['project_id' => $project->id]));
    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z', $adHoc);

    $otherTask = editTimeTaskFor($other);

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, [
            'project_id' => $other->id,
            'task_id'    => $otherTask->id,
        ]))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($adHoc, $entry, $other, $otherTask) {
        expect(Task::query()->find($adHoc->id))->toBeNull()
            ->and(TimeEntry::query()->findOrFail($entry->id)->task_id)->toBe($otherTask->id)
            ->and(TimeEntry::query()->findOrFail($entry->id)->project_id)->toBe($other->id);
    });
});

test('a legacy one-off task is discarded when its entry moves to a real task', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $adHoc = $organization->run(fn() => Task::factory()->adHoc()->create(['project_id' => $project->id]));
    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T11:00:00Z', $adHoc);

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, [
            'task_id' => editTimeTaskFor($project)->id,
        ]))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($adHoc, $entry) {
        expect(Task::query()->find($adHoc->id))->toBeNull()
            ->and(TimeEntry::query()->findOrFail($entry->id)->task_id)->not->toBe($adHoc->id);
    });
});

test('a one-off task is hidden from the page task options', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $organization->run(function () use ($project) {
        Task::factory()->create(['project_id' => $project->id, 'title' => 'Planned work']);
        Task::factory()->adHoc()->create(['project_id' => $project->id, 'title' => 'One-off work']);
    });

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn($page) => $page
            ->has('projects.0.tasks', 1)
            ->where('projects.0.tasks.0.title', 'Planned work')
            ->etc());
});
