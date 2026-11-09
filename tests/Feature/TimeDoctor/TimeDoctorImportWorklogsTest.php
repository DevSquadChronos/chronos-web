<?php

declare(strict_types = 1);

use App\Enums\TimeDoctorImportItemOutcome;
use App\Enums\TimeDoctorImportStatus;
use App\Enums\TimeEntryAdjustmentAction;
use App\Enums\TimeEntrySource;
use App\Models\OrganizationUser;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeDoctorImportItem;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    setUpTimeDoctorImport();
    $this->travelTo('2026-11-10 12:00:00');
});

const TD_FIRST_WEEK = '2026-11-02';

/**
 * @param list<array<string, mixed>> $rows worklog rows of user u1
 *
 * @return array{users: list<array<string, mixed>>, projects: list<array<string, mixed>>, tasks: list<array<string, mixed>>, worklogs: array<string, list<array<string, mixed>>>}
 */
function worklogCompany(array $rows): array
{
    return [
        'users'    => [tdUserRow('u1', 'ana@example.com', 'Ana')],
        'projects' => [tdProjectRow('p1', 'Site')],
        'tasks'    => [tdTaskRow('t1', 'p1', 'Login')],
        'worklogs' => ['u1' => $rows],
    ];
}

function reconnectTimeDoctor(App\Models\Organization $organization, App\Models\TimeDoctorConnection $connection): void
{
    $organization->run(fn() => $connection->refresh()->update(['email' => 'a@b.com', 'password' => 'secret', 'status' => 'connected', 'token' => null]));
}

/** @return list<TimeEntry> */
function importedEntries(App\Models\Organization $organization): array
{
    return $organization->run(fn() => TimeEntry::query()->orderBy('started_at')->get()->all());
}

test('finished entries are imported in UTC linked to project and task and a running one is not', function () {
    [$organization, $owner] = connectedTimeDoctorOrganization();
    fakeTimeDoctorCompany(worklogCompany([
        tdWorklogRow('u1', '2026-11-03T09:00:00Z', 3 * 3600, ['projectId' => 'p1', 'taskId' => 't1']),
        tdWorklogRow('u1', '2026-11-03T13:00:00Z', 3 * 3600, ['projectId' => 'p1', 'taskId' => 't1']),
        tdWorklogRow('u1', '2026-11-03T18:00:00Z', 0, ['projectId' => 'p1', 'taskId' => 't1']),
    ]));

    $import  = runTimeDoctorImport($organization, $owner, TD_FIRST_WEEK);
    $entries = importedEntries($organization);
    $project = $organization->run(fn() => Project::query()->firstOrFail());
    $task    = $organization->run(fn() => Task::query()->firstOrFail());

    expect($import->status)->toBe(TimeDoctorImportStatus::Completed)
        ->and($entries)->toHaveCount(2)
        ->and(array_sum(array_map(fn(TimeEntry $entry) => $entry->tracked_seconds, $entries)))->toBe(6 * 3600)
        ->and($entries[0]->started_at->utc()->toIso8601String())->toBe('2026-11-03T09:00:00+00:00')
        ->and($entries[0]->ended_at?->utc()->toIso8601String())->toBe('2026-11-03T12:00:00+00:00')
        ->and($entries[0]->captured_seconds)->toBe(3 * 3600)
        ->and($entries[0]->project_id)->toBe($project->id)
        ->and($entries[0]->task_id)->toBe($task->id)
        ->and($entries[0]->source)->toBe(TimeEntrySource::Tracked)
        ->and($entries[0]->created_at)->not->toBeNull()
        ->and($entries[0]->updated_at)->not->toBeNull()
        ->and($import->summary['worklogs'])->toEqual(['created' => 2, 'updated' => 0, 'skipped' => 0, 'failed' => 0]);
});

test('entries without a task or project are imported unlinked and a project without task keeps the project', function () {
    [$organization, $owner] = connectedTimeDoctorOrganization();
    fakeTimeDoctorCompany(worklogCompany([
        tdWorklogRow('u1', '2026-11-03T09:00:00Z', 3600),
        tdWorklogRow('u1', '2026-11-03T10:00:00Z', 3600, ['projectId' => 'p1']),
        tdWorklogRow('u1', '2026-11-03T11:00:00Z', 3600, ['projectId' => 'nope', 'taskId' => 'nope']),
    ]));

    runTimeDoctorImport($organization, $owner, TD_FIRST_WEEK);
    $entries = importedEntries($organization);
    $project = $organization->run(fn() => Project::query()->firstOrFail());

    expect($entries)->toHaveCount(3)
        ->and([$entries[0]->project_id, $entries[0]->task_id])->toBe([null, null])
        ->and([$entries[1]->project_id, $entries[1]->task_id])->toBe([$project->id, null])
        ->and([$entries[2]->project_id, $entries[2]->task_id])->toBe([null, null]);
});

test('the time doctor mode maps to the source', function (?string $mode, TimeEntrySource $source) {
    [$organization, $owner] = connectedTimeDoctorOrganization();
    fakeTimeDoctorCompany(worklogCompany([tdWorklogRow('u1', '2026-11-03T09:00:00Z', 3600, ['mode' => $mode])]));

    runTimeDoctorImport($organization, $owner, TD_FIRST_WEEK);

    expect(importedEntries($organization)[0]->source)->toBe($source);
})->with([
    'manual'   => ['manual', TimeEntrySource::Manual],
    'computer' => ['computer', TimeEntrySource::Tracked],
    'mobile'   => ['mobile', TimeEntrySource::Tracked],
    'none'     => [null, TimeEntrySource::Tracked],
]);

test('a manual reason becomes an adjustment authored by the importing admin', function () {
    [$organization, $owner] = connectedTimeDoctorOrganization();
    fakeTimeDoctorCompany(worklogCompany([
        tdWorklogRow('u1', '2026-11-03T09:00:00Z', 3600, ['mode' => 'manual', 'reason' => 'Forgot to start the timer']),
    ]));

    runTimeDoctorImport($organization, $owner, TD_FIRST_WEEK);

    $entry      = importedEntries($organization)[0];
    $adjustment = $organization->run(fn() => TimeEntryAdjustment::query()->sole());
    $note       = $organization->run(fn() => TimeEntry::query()->withLatestAdjustment()->first()?->latest_adjustment_reason);

    expect($entry->source)->toBe(TimeEntrySource::Manual)
        ->and($entry->manually_adjusted_at)->not->toBeNull()
        ->and($adjustment->time_entry_id)->toBe($entry->id)
        ->and($adjustment->user_id)->toBe($owner->id)
        ->and($adjustment->action)->toBe(TimeEntryAdjustmentAction::Created)
        ->and($adjustment->reason)->toBe('Forgot to start the timer')
        ->and($note)->toBe('Forgot to start the timer');
});

test('a reason is capped at 500 characters and ignored for tracked entries', function () {
    [$organization, $owner] = connectedTimeDoctorOrganization();
    fakeTimeDoctorCompany(worklogCompany([
        tdWorklogRow('u1', '2026-11-03T09:00:00Z', 3600, ['mode' => 'manual', 'reason' => str_repeat('é', 600)]),
        tdWorklogRow('u1', '2026-11-03T11:00:00Z', 3600, ['mode' => 'computer', 'reason' => 'ignored']),
    ]));

    runTimeDoctorImport($organization, $owner, TD_FIRST_WEEK);

    $reasons = $organization->run(fn() => TimeEntryAdjustment::query()->pluck('reason')->all());

    expect($reasons)->toBe([str_repeat('é', 500)]);
});

test('re-running creates nothing new and updates changed values', function () {
    [$organization, $owner, $connection] = connectedTimeDoctorOrganization();
    $company                             = worklogCompany([
        tdWorklogRow('u1', '2026-11-03T09:00:00Z', 3600, ['mode' => 'manual', 'reason' => 'Late', 'projectId' => 'p1']),
    ]);
    fakeTimeDoctorCompany($company);
    runTimeDoctorImport($organization, $owner, TD_FIRST_WEEK);

    reconnectTimeDoctor($organization, $connection);
    $second = runTimeDoctorImport($organization, $owner, TD_FIRST_WEEK);

    expect(importedEntries($organization))->toHaveCount(1)
        ->and($organization->run(fn() => TimeEntryAdjustment::query()->count()))->toBe(1)
        ->and($second->summary['worklogs'])->toEqual(['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0]);

    $company['worklogs']['u1'][0]['time'] = 7200;
    fakeTimeDoctorCompany($company);
    reconnectTimeDoctor($organization, $connection);
    $third = runTimeDoctorImport($organization, $owner, TD_FIRST_WEEK);

    expect(importedEntries($organization))->toHaveCount(1)
        ->and(importedEntries($organization)[0]->tracked_seconds)->toBe(7200)
        ->and($organization->run(fn() => TimeEntryAdjustment::query()->count()))->toBe(1)
        ->and($third->summary['worklogs']['updated'])->toBe(1)
        ->and($third->summary['worklogs']['created'])->toBe(0);
});

test('a new reason on an existing entry adds one adjustment and never repeats', function () {
    [$organization, $owner, $connection] = connectedTimeDoctorOrganization();
    $company                             = worklogCompany([tdWorklogRow('u1', '2026-11-03T09:00:00Z', 3600, ['mode' => 'manual', 'reason' => 'First'])]);
    fakeTimeDoctorCompany($company);
    runTimeDoctorImport($organization, $owner, TD_FIRST_WEEK);

    $company['worklogs']['u1'][0]['reason'] = 'Second';
    fakeTimeDoctorCompany($company);

    foreach ([1, 2] as $_) {
        reconnectTimeDoctor($organization, $connection);
        runTimeDoctorImport($organization, $owner, TD_FIRST_WEEK);
    }

    $adjustments = $organization->run(fn() => TimeEntryAdjustment::query()->orderBy('id')->get());

    expect($adjustments->pluck('reason')->all())->toBe(['First', 'Second'])
        ->and($adjustments->last()?->action)->toBe(TimeEntryAdjustmentAction::Updated);
});

test('two time doctor entries with the same key collapse into one time entry', function () {
    [$organization, $owner] = connectedTimeDoctorOrganization();
    fakeTimeDoctorCompany(worklogCompany([
        tdWorklogRow('u1', '2026-11-03T09:00:00Z', 3600),
        tdWorklogRow('u1', '2026-11-03T09:00:00Z', 5400),
    ]));

    runTimeDoctorImport($organization, $owner, TD_FIRST_WEEK);

    expect(importedEntries($organization))->toHaveCount(1)
        ->and(importedEntries($organization)[0]->tracked_seconds)->toBe(5400);
});

test('an overlap keeps the Chronos entry and lists the time doctor entry as skipped', function () {
    [$organization, $owner, $connection] = connectedTimeDoctorOrganization();
    fakeTimeDoctorCompany(worklogCompany([]));
    runTimeDoctorImport($organization, $owner, TD_FIRST_WEEK);

    $userId   = (int) DB::table('organization_user')->where('time_doctor_id', 'u1')->value('user_id');
    $existing = $organization->run(fn() => TimeEntry::factory()->forUser($userId)->create([
        'project_id'       => null,
        'started_at'       => '2026-11-03 09:30:00.000',
        'ended_at'         => '2026-11-03 10:30:00.000',
        'captured_seconds' => 3600,
        'tracked_seconds'  => 3600,
    ]));

    fakeTimeDoctorCompany(worklogCompany([
        tdWorklogRow('u1', '2026-11-03T09:00:00Z', 3600),
        tdWorklogRow('u1', '2026-11-03T10:30:00Z', 3600),
    ]));
    reconnectTimeDoctor($organization, $connection);
    $import = runTimeDoctorImport($organization, $owner, TD_FIRST_WEEK);

    $item = $organization->run(fn() => TimeDoctorImportItem::query()->where('outcome', TimeDoctorImportItemOutcome::Skipped)->sole());

    expect(importedEntries($organization))->toHaveCount(2)
        ->and($organization->run(fn() => $existing->fresh()->tracked_seconds))->toBe(3600)
        ->and($item->reason)->toBe('overlaps an existing time entry')
        ->and($item->context['started_at'])->toBe('2026-11-03T09:00:00.000Z')
        ->and($import->summary['worklogs'])->toMatchArray(['created' => 1, 'skipped' => 1])
        ->and($import->status)->toBe(TimeDoctorImportStatus::CompletedWithFailures);
});

test('a soft deleted Chronos entry does not block an import', function () {
    [$organization, $owner, $connection] = connectedTimeDoctorOrganization();
    fakeTimeDoctorCompany(worklogCompany([]));
    runTimeDoctorImport($organization, $owner, TD_FIRST_WEEK);

    $userId = (int) DB::table('organization_user')->where('time_doctor_id', 'u1')->value('user_id');
    $organization->run(fn() => TimeEntry::factory()->forUser($userId)->create([
        'project_id'       => null,
        'started_at'       => '2026-11-03 09:00:00.000',
        'ended_at'         => '2026-11-03 10:00:00.000',
        'captured_seconds' => 3600,
        'tracked_seconds'  => 3600,
        'deleted_at'       => now(),
    ]));

    fakeTimeDoctorCompany(worklogCompany([tdWorklogRow('u1', '2026-11-03T09:00:00Z', 3600)]));
    reconnectTimeDoctor($organization, $connection);
    runTimeDoctorImport($organization, $owner, TD_FIRST_WEEK);

    expect($organization->run(fn() => TimeEntry::query()->whereNotNull('time_doctor_key')->count()))->toBe(1);
});

test('deactivated members are imported too', function () {
    [$organization, $owner] = connectedTimeDoctorOrganization();
    fakeTimeDoctorCompany(worklogCompany([tdWorklogRow('u1', '2026-11-03T09:00:00Z', 3600)]));
    $company             = worklogCompany([tdWorklogRow('u1', '2026-11-03T09:00:00Z', 3600)]);
    $company['users'][0] = tdUserRow('u1', 'ana@example.com', 'Ana', false);
    fakeTimeDoctorCompany($company);

    runTimeDoctorImport($organization, $owner, TD_FIRST_WEEK);

    expect(importedEntries($organization))->toHaveCount(1)
        ->and(OrganizationUser::query()->where('time_doctor_id', 'u1')->exists())->toBeTrue();
});
