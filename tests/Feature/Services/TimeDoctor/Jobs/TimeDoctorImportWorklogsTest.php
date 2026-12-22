<?php

declare(strict_types = 1);

use App\Enums\TimeEntryAdjustmentAction;
use App\Enums\TimeEntrySource;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->travelTo('2026-11-10 12:00:00');
});

const TD_FIRST_WEEK = '2026-11-02';

/**
 * Fakes the worklog endpoint only. Like the real API it answers each weekly window with the rows of the
 * requested user that start inside it. The rows are read by reference, so a test can change them between runs.
 *
 * @param list<array<string, mixed>> $rows
 */
function fakeWindowedWorklogs(array &$rows): void
{
    Http::fake(['td.test/api/1.0/activity/worklog*' => function (Request $request) use (&$rows) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        $inWindow = array_values(array_filter(
            $rows,
            fn(array $row) => $row['userId'] === ($query['user'] ?? '')
                && strtotime($row['start']) >= strtotime($query['from'])
                && strtotime($row['start']) < strtotime($query['to']),
        ));

        return Http::response(['data' => [$inWindow]]);
    }]);
}

/** A member of the organization already linked to the Time Doctor user `u1`. */
function linkedTimeDoctorMember(Organization $organization): User
{
    $user = activeMemberOf($organization);

    OrganizationUser::query()->forMember($organization, $user)->update(['time_doctor_id' => 'u1']);

    return $user;
}

/** @return list<TimeEntry> */
function importedEntries(Organization $organization): array
{
    return $organization->run(fn() => TimeEntry::query()->orderBy('started_at')->get()->all());
}

test('finished entries are imported in UTC linked to project and task and a running one is not', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    linkedTimeDoctorMember($organization);
    [$project, $task] = $organization->run(function () {
        $project = Project::factory()->create(['name' => 'Site', 'time_doctor_id' => 'p1']);
        $task    = Task::factory()->create(['project_id' => $project->id, 'title' => 'Login', 'time_doctor_id' => 't1']);

        return [$project, $task];
    });
    $rows = [
        ['userId' => 'u1', 'start' => '2026-11-03T09:00:00Z', 'time' => 3 * 3600, 'mode' => 'computer', 'projectId' => 'p1', 'taskId' => 't1'],
        ['userId' => 'u1', 'start' => '2026-11-03T13:00:00Z', 'time' => 3 * 3600, 'mode' => 'computer', 'projectId' => 'p1', 'taskId' => 't1'],
        ['userId' => 'u1', 'start' => '2026-11-03T18:00:00Z', 'time' => 0, 'mode' => 'computer', 'projectId' => 'p1', 'taskId' => 't1'],
    ];
    fakeWindowedWorklogs($rows);

    $summary = $this->runTimeDoctorEntities($organization, $connection, TD_FIRST_WEEK)->import_summary;
    $entries = importedEntries($organization);

    expect($entries)->toHaveCount(2)
        ->and(array_sum(array_map(fn(TimeEntry $entry) => $entry->tracked_seconds, $entries)))->toBe(6 * 3600)
        ->and($entries[0]->started_at->utc()->toIso8601String())->toBe('2026-11-03T09:00:00+00:00')
        ->and($entries[0]->ended_at?->utc()->toIso8601String())->toBe('2026-11-03T12:00:00+00:00')
        ->and($entries[0]->captured_seconds)->toBe(3 * 3600)
        ->and($entries[0]->project_id)->toBe($project->id)
        ->and($entries[0]->task_id)->toBe($task->id)
        ->and($entries[0]->source)->toBe(TimeEntrySource::Tracked)
        ->and($entries[0]->created_at)->not->toBeNull()
        ->and($entries[0]->updated_at)->not->toBeNull()
        ->and($summary['counts']['time_entry'])->toEqual(['created' => 2, 'updated' => 0, 'skipped' => 0, 'failed' => 0]);
});

test('entries without a task or project are imported unlinked and a project without task keeps the project', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    linkedTimeDoctorMember($organization);
    $project = $organization->run(fn() => Project::factory()->create(['name' => 'Site', 'time_doctor_id' => 'p1']));
    $rows    = [
        ['userId' => 'u1', 'start' => '2026-11-03T09:00:00Z', 'time' => 3600, 'mode' => 'computer'],
        ['userId' => 'u1', 'start' => '2026-11-03T10:00:00Z', 'time' => 3600, 'mode' => 'computer', 'projectId' => 'p1'],
        ['userId' => 'u1', 'start' => '2026-11-03T11:00:00Z', 'time' => 3600, 'mode' => 'computer', 'projectId' => 'nope', 'taskId' => 'nope'],
    ];
    fakeWindowedWorklogs($rows);

    $this->runTimeDoctorEntities($organization, $connection, TD_FIRST_WEEK);
    $entries = importedEntries($organization);

    expect($entries)->toHaveCount(3)
        ->and([$entries[0]->project_id, $entries[0]->task_id])->toBe([null, null])
        ->and([$entries[1]->project_id, $entries[1]->task_id])->toBe([$project->id, null])
        ->and([$entries[2]->project_id, $entries[2]->task_id])->toBe([null, null]);
});

test('the time doctor mode maps to the source', function (?string $mode, TimeEntrySource $source): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    linkedTimeDoctorMember($organization);
    $rows = [['userId' => 'u1', 'start' => '2026-11-03T09:00:00Z', 'time' => 3600, 'mode' => $mode]];
    fakeWindowedWorklogs($rows);

    $this->runTimeDoctorEntities($organization, $connection, TD_FIRST_WEEK);

    expect(importedEntries($organization)[0]->source)->toBe($source);
})->with([
    'manual'   => ['manual', TimeEntrySource::Manual],
    'computer' => ['computer', TimeEntrySource::Tracked],
    'mobile'   => ['mobile', TimeEntrySource::Tracked],
    'none'     => [null, TimeEntrySource::Tracked],
]);

test('a manual reason becomes an adjustment authored by the importing admin', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    linkedTimeDoctorMember($organization);
    $rows = [['userId' => 'u1', 'start' => '2026-11-03T09:00:00Z', 'time' => 3600, 'mode' => 'manual', 'reason' => 'Forgot to start the timer']];
    fakeWindowedWorklogs($rows);

    $summary = $this->runTimeDoctorEntities($organization, $connection, TD_FIRST_WEEK)->import_summary;

    $entry      = importedEntries($organization)[0];
    $adjustment = $organization->run(fn() => TimeEntryAdjustment::query()->sole());
    $note       = $organization->run(fn() => TimeEntry::query()->withLatestAdjustment()->first()?->latest_adjustment_reason);

    expect($entry->source)->toBe(TimeEntrySource::Manual)
        ->and($entry->manually_adjusted_at)->not->toBeNull()
        ->and($adjustment->time_entry_id)->toBe($entry->id)
        ->and($adjustment->user_id)->toBe($connection->connected_by_user_id)
        ->and($adjustment->action)->toBe(TimeEntryAdjustmentAction::Created)
        ->and($adjustment->reason)->toBe('Forgot to start the timer')
        ->and($note)->toBe('Forgot to start the timer');
});

test('a reason is capped at 500 characters and ignored for tracked entries', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    linkedTimeDoctorMember($organization);
    $rows = [
        ['userId' => 'u1', 'start' => '2026-11-03T09:00:00Z', 'time' => 3600, 'mode' => 'manual', 'reason' => str_repeat('é', 600)],
        ['userId' => 'u1', 'start' => '2026-11-03T11:00:00Z', 'time' => 3600, 'mode' => 'computer', 'reason' => 'ignored'],
    ];
    fakeWindowedWorklogs($rows);

    $this->runTimeDoctorEntities($organization, $connection, TD_FIRST_WEEK);

    $reasons = $organization->run(fn() => TimeEntryAdjustment::query()->pluck('reason')->all());

    expect($reasons)->toBe([str_repeat('é', 500)]);
});

test('re-running creates nothing new and updates changed values', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    linkedTimeDoctorMember($organization);
    $organization->run(fn() => Project::factory()->create(['name' => 'Site', 'time_doctor_id' => 'p1']));
    $rows = [['userId' => 'u1', 'start' => '2026-11-03T09:00:00Z', 'time' => 3600, 'mode' => 'manual', 'reason' => 'Late', 'projectId' => 'p1']];
    fakeWindowedWorklogs($rows);
    $this->runTimeDoctorEntities($organization, $connection, TD_FIRST_WEEK);

    $second = $this->runTimeDoctorEntities($organization, $connection, TD_FIRST_WEEK)->import_summary;

    expect(importedEntries($organization))->toHaveCount(1)
        ->and($organization->run(fn() => TimeEntryAdjustment::query()->count()))->toBe(1)
        ->and($second['counts']['time_entry'])->toEqual(['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0]);

    $rows[0]['time'] = 7200;
    $third           = $this->runTimeDoctorEntities($organization, $connection, TD_FIRST_WEEK)->import_summary;

    expect(importedEntries($organization))->toHaveCount(1)
        ->and(importedEntries($organization)[0]->tracked_seconds)->toBe(7200)
        ->and($organization->run(fn() => TimeEntryAdjustment::query()->count()))->toBe(1)
        ->and($third['counts']['time_entry']['updated'])->toBe(1)
        ->and($third['counts']['time_entry']['created'])->toBe(0);
});

test('a new reason on an existing entry adds one adjustment and never repeats', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    linkedTimeDoctorMember($organization);
    $rows = [['userId' => 'u1', 'start' => '2026-11-03T09:00:00Z', 'time' => 3600, 'mode' => 'manual', 'reason' => 'First']];
    fakeWindowedWorklogs($rows);
    $this->runTimeDoctorEntities($organization, $connection, TD_FIRST_WEEK);

    $rows[0]['reason'] = 'Second';

    foreach ([1, 2] as $_) {
        $this->runTimeDoctorEntities($organization, $connection, TD_FIRST_WEEK);
    }

    $adjustments = $organization->run(fn() => TimeEntryAdjustment::query()->orderBy('id')->get());

    expect($adjustments->pluck('reason')->all())->toBe(['First', 'Second'])
        ->and($adjustments->last()?->action)->toBe(TimeEntryAdjustmentAction::Updated);
});

test('two time doctor entries with the same key collapse into one time entry', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    linkedTimeDoctorMember($organization);
    $rows = [
        ['userId' => 'u1', 'start' => '2026-11-03T09:00:00Z', 'time' => 3600, 'mode' => 'computer'],
        ['userId' => 'u1', 'start' => '2026-11-03T09:00:00Z', 'time' => 5400, 'mode' => 'computer'],
    ];
    fakeWindowedWorklogs($rows);

    $this->runTimeDoctorEntities($organization, $connection, TD_FIRST_WEEK);

    expect(importedEntries($organization))->toHaveCount(1)
        ->and(importedEntries($organization)[0]->tracked_seconds)->toBe(5400);
});

test('an overlap keeps the Chronos entry and lists the time doctor entry as skipped', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    $member                        = linkedTimeDoctorMember($organization);
    $existing                      = $organization->run(fn() => TimeEntry::factory()->forUser($member->id)->create([
        'project_id'       => null,
        'started_at'       => '2026-11-03 09:30:00.000',
        'ended_at'         => '2026-11-03 10:30:00.000',
        'captured_seconds' => 3600,
        'tracked_seconds'  => 3600,
    ]));
    $rows = [
        ['userId' => 'u1', 'start' => '2026-11-03T09:00:00Z', 'time' => 3600, 'mode' => 'computer'],
        ['userId' => 'u1', 'start' => '2026-11-03T10:30:00Z', 'time' => 3600, 'mode' => 'computer'],
    ];
    fakeWindowedWorklogs($rows);

    $summary = $this->runTimeDoctorEntities($organization, $connection, TD_FIRST_WEEK)->import_summary;

    $item = $summary['skipped']['items'][0];

    expect(importedEntries($organization))->toHaveCount(2)
        ->and($organization->run(fn() => $existing->fresh()->tracked_seconds))->toBe(3600)
        ->and($item['reason'])->toBe('overlaps an existing time entry')
        ->and($item['startedAt'])->toBe('2026-11-03T09:00:00.000Z')
        ->and($summary['counts']['time_entry'])->toMatchArray(['created' => 1, 'skipped' => 1]);
});

test('a soft deleted Chronos entry does not block an import', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    $member                        = linkedTimeDoctorMember($organization);
    $organization->run(fn() => TimeEntry::factory()->forUser($member->id)->create([
        'project_id'       => null,
        'started_at'       => '2026-11-03 09:00:00.000',
        'ended_at'         => '2026-11-03 10:00:00.000',
        'captured_seconds' => 3600,
        'tracked_seconds'  => 3600,
        'deleted_at'       => now(),
    ]));
    $rows = [['userId' => 'u1', 'start' => '2026-11-03T09:00:00Z', 'time' => 3600, 'mode' => 'computer']];
    fakeWindowedWorklogs($rows);

    $this->runTimeDoctorEntities($organization, $connection, TD_FIRST_WEEK);

    expect($organization->run(fn() => TimeEntry::query()->whereNotNull('time_doctor_key')->count()))->toBe(1);
});

test('deactivated members are imported too', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    Http::fake(['td.test/api/1.0/users*' => Http::response(['data' => [
        ['id' => 'u1', 'email' => 'ana@example.com', 'name' => 'Ana', 'active' => false, 'deletedAt' => null],
    ]])]);
    $rows = [['userId' => 'u1', 'start' => '2026-11-03T09:00:00Z', 'time' => 3600, 'mode' => 'computer']];
    fakeWindowedWorklogs($rows);

    $this->runTimeDoctorEntities($organization, $connection, TD_FIRST_WEEK);

    expect(importedEntries($organization))->toHaveCount(1)
        ->and(OrganizationUser::query()->where('time_doctor_id', 'u1')->whereNotNull('deactivated_at')->exists())->toBeTrue();
});

test('users become members of the projects they have imported time on and a re-run adds nothing', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    $member                        = linkedTimeDoctorMember($organization);
    $organization->run(function (): void {
        Project::factory()->create(['name' => 'Alpha', 'time_doctor_id' => 'p1']);
        Project::factory()->create(['name' => 'Beta', 'time_doctor_id' => 'p2']);
    });
    $rows = [
        ['userId' => 'u1', 'start' => '2026-11-03T09:00:00Z', 'time' => 3600, 'mode' => 'computer', 'projectId' => 'p1'],
        ['userId' => 'u1', 'start' => '2026-11-03T11:00:00Z', 'time' => 3600, 'mode' => 'computer', 'projectId' => 'p1'],
        ['userId' => 'u1', 'start' => '2026-11-04T09:00:00Z', 'time' => 3600, 'mode' => 'computer'],
    ];
    fakeWindowedWorklogs($rows);

    $first  = $this->runTimeDoctorEntities($organization, $connection, TD_FIRST_WEEK)->import_summary;
    $second = $this->runTimeDoctorEntities($organization, $connection, TD_FIRST_WEEK)->import_summary;

    expect(DB::table('project_user')->where('organization_id', $organization->id)->get(['user_id', 'project_id'])->all())
        ->toHaveCount(1)
        ->and(DB::table('project_user')->where('user_id', $member->id)->exists())->toBeTrue()
        ->and($first['counts']['project_member']['created'])->toBe(1)
        ->and($second['counts']['project_member']['created'])->toBe(0);
});

test('an imported entry deleted in chronos is left alone when it changes in time doctor', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    linkedTimeDoctorMember($organization);
    $rows = [['userId' => 'u1', 'start' => '2026-11-03T09:00:00Z', 'time' => 3600, 'mode' => 'computer']];
    fakeWindowedWorklogs($rows);
    $this->runTimeDoctorEntities($organization, $connection, TD_FIRST_WEEK);
    $organization->run(fn() => TimeEntry::query()->sole()->delete());

    $rows[0]['time'] = 7200;
    $second          = $this->runTimeDoctorEntities($organization, $connection, TD_FIRST_WEEK)->import_summary;

    $entry = $organization->run(fn() => TimeEntry::withTrashed()->sole());

    expect($entry->trashed())->toBeTrue()
        ->and($entry->tracked_seconds)->toBe(3600)
        ->and($second['counts']['time_entry']['updated'])->toBe(0);
});

test('an entry that names only its task takes the project of that task', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    linkedTimeDoctorMember($organization);
    $task = $organization->run(fn() => Task::factory()->for(Project::factory())->create(['time_doctor_id' => 't1']));
    $rows = [['userId' => 'u1', 'start' => '2026-11-03T09:00:00Z', 'time' => 3600, 'mode' => 'computer', 'taskId' => 't1']];
    fakeWindowedWorklogs($rows);

    $this->runTimeDoctorEntities($organization, $connection, TD_FIRST_WEEK);

    $entry = importedEntries($organization)[0];

    expect($entry->task_id)->toBe($task->id)
        ->and($entry->project_id)->toBe($task->project_id);
});
