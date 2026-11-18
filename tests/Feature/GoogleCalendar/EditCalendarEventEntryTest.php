<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

/** @return array{0: Project, 1: Task} */
function meetingTaskOf(Organization $organization, User $member): array
{
    return $organization->run(function () use ($member): array {
        $calendarProject = Project::factory()->create(['name' => Project::CALENDAR_NAME, 'is_calendar' => true]);

        return [$calendarProject, Task::factory()->create([
            'project_id'        => $calendarProject->id,
            'user_id'           => $member->id,
            'title'             => 'Daily standup',
            'calendar_event_id' => 'standup_20260915T090000Z',
        ])];
    });
}

test('an entry tracked on a meeting can have its times changed', function (string $actorRole): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $actor        = $actorRole === 'member' ? $member : activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);

    [$calendarProject, $meetingTask] = meetingTaskOf($organization, $member);
    $entry                           = editTimeEntryFor($organization, $member, $calendarProject, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z', $meetingTask);

    actingAs($actor)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($calendarProject, $entry, [
            'task_id'  => $meetingTask->id,
            'ended_at' => '2026-09-15T09:45:00.000Z',
            ...($actor->is($member) ? [] : ['member' => $member->id]),
        ]))
        ->assertSessionHasNoErrors();

    $entry = $organization->run(fn() => TimeEntry::query()->findOrFail($entry->id));

    expect($entry->ended_at->toIso8601ZuluString())->toBe('2026-09-15T09:45:00Z')
        ->and($entry->project_id)->toBe($calendarProject->id)
        ->and($entry->task_id)->toBe($meetingTask->id);
})->with(['member', 'admin']);

test('an entry on a project the member has left still cannot be saved as it is', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);
    $task         = $organization->run(fn() => editTimeTaskFor($project));
    $entry        = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z', $task);

    $organization->run(fn() => DB::table('project_user')->where('project_id', $project->id)->delete());

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry, [
            'task_id'  => $task->id,
            'ended_at' => '2026-09-15T09:45:00.000Z',
        ]))
        ->assertSessionHasErrors('project_id');
});

test('an entry cannot be moved onto a meeting task', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);
    $entry        = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    [$calendarProject, $meetingTask] = meetingTaskOf($organization, $member);

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($calendarProject, $entry, ['task_id' => $meetingTask->id]))
        ->assertSessionHasErrors('project_id');

    expect($organization->run(fn() => TimeEntry::query()->findOrFail($entry->id)->project_id))->toBe($project->id);
});

test('an entry tracked on a meeting keeps the meeting only as a pair', function (string $swapped, string $errorField): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);
    $otherTask    = $organization->run(fn() => editTimeTaskFor($project));

    [$calendarProject, $meetingTask] = meetingTaskOf($organization, $member);
    $entry                           = editTimeEntryFor($organization, $member, $calendarProject, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z', $meetingTask);

    $payload = $swapped === 'project'
        ? timeEntryUpdatePayload($project, $entry, ['task_id' => $meetingTask->id])
        : timeEntryUpdatePayload($calendarProject, $entry, ['task_id' => $otherTask->id]);

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), $payload)
        ->assertSessionHasErrors($errorField);

    $entry = $organization->run(fn() => TimeEntry::query()->findOrFail($entry->id));

    expect([$entry->project_id, $entry->task_id])->toBe([$calendarProject->id, $meetingTask->id]);
})->with([
    'project swapped' => ['project', 'task_id'],
    'task swapped'    => ['task', 'project_id'],
]);
