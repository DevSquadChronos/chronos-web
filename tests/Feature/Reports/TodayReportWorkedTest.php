<?php

declare(strict_types = 1);

use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\TrackingSessionPeriod;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Support\TodayReport;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-04T15:00:00Z'));
});

test('PTO time and tracked time add up, and the status follows the tracking', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $org    = $owner->currentOrganization;
    $member = TodayReport::member($org, 'Ana');

    $org->run(fn() => TimeEntry::factory()->pto()->forUser($member->id)->create([
        'started_at' => '2026-11-04 00:00:00',
        'ended_at'   => '2026-11-04 08:00:00',
    ]));
    editTimeEntryFor($org, $member, editTimeProjectFor($org, $member), '2026-11-04T09:00:00Z', '2026-11-04T11:00:00Z');

    $row = TodayReport::rowOf(TodayReport::rows($owner), $member);

    expect($row['workedSeconds'])->toBe(8 * 3600 + 2 * 3600)
        ->and($row['status'])->toBe('paused')
        ->and($row['startedAt'])->toBe('2026-11-04T09:00:00.000Z');
});

test('bands cover the whole day, with no early-morning or evening cut-off', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $org    = $owner->currentOrganization;
    $member = TodayReport::member($org, 'Ana');

    editTimeEntryFor($org, $member, editTimeProjectFor($org, $member), '2026-11-04T06:00:00Z', '2026-11-04T08:30:00Z');

    $row = TodayReport::rowOf(TodayReport::rows($owner), $member);

    expect($row['startedAt'])->toBe('2026-11-04T06:00:00.000Z')
        ->and($row['workedSeconds'])->toBe(9000)
        ->and($row['bands'])->toHaveCount(1)
        ->and($row['bands'][0]['startedAt'])->toBe('2026-11-04T06:00:00.000Z')
        ->and($row['bands'][0]['endedAt'])->toBe('2026-11-04T08:30:00.000Z');
});

test('a band never runs past the end of the day', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-04T23:00:00Z'));

    $owner  = User::factory()->withOrganization()->create();
    $org    = $owner->currentOrganization;
    $member = TodayReport::member($org, 'Ana');

    editTimeEntryFor($org, $member, editTimeProjectFor($org, $member), '2026-11-04T22:00:00Z', null);

    $row = TodayReport::rowOf(TodayReport::rows($owner), $member);

    expect($row['bands'][0]['startedAt'])->toBe('2026-11-04T22:00:00.000Z')
        ->and($row['bands'][0]['endedAt'])->toBe('2026-11-04T23:00:00.000Z');
});

test('time carried over from the previous day shows as a band but is not counted', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $org    = $owner->currentOrganization;
    $member = TodayReport::member($org, 'Ana');

    editTimeEntryFor($org, $member, editTimeProjectFor($org, $member), '2026-11-03T23:00:00Z', '2026-11-04T09:00:00Z');

    $row = TodayReport::rowOf(TodayReport::rows($owner), $member);

    expect($row['workedSeconds'])->toBe(0)
        ->and($row['startedAt'])->toBeNull()
        ->and($row['bands'])->toHaveCount(1)
        ->and($row['bands'][0]['startedAt'])->toBe('2026-11-04T00:00:00.000Z')
        ->and($row['bands'][0]['endedAt'])->toBe('2026-11-04T09:00:00.000Z');
});

test('a running entry adds the seconds the tracker has not synced yet', function (): void {
    $owner   = User::factory()->withOrganization()->create();
    $org     = $owner->currentOrganization;
    $member  = TodayReport::member($org, 'Ana');
    $project = editTimeProjectFor($org, $member);
    $entry   = editTimeEntryFor($org, $member, $project, '2026-11-04T13:00:00Z', null);

    $org->run(function () use ($member, $project, $entry): void {
        $task    = Task::factory()->create(['project_id' => $project->id]);
        $session = TrackingSession::factory()->startedBy($member)->create(['task_id' => $task->id, 'unsynced_elapsed_ms' => 120_000]);

        TrackingSessionPeriod::factory()->open()->create(['tracking_session_id' => $session->id, 'time_entry_id' => $entry->id]);
    });

    expect(TodayReport::rowOf(TodayReport::rows($owner), $member)['workedSeconds'])->toBe(120);
});

test('each person uses their own time zone to decide what today is', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-04T15:30:00Z'));

    $owner    = User::factory()->withOrganization()->create();
    $org      = $owner->currentOrganization;
    $brisbane = TodayReport::member($org, 'Ana', 'Australia/Brisbane');
    $utc      = TodayReport::member($org, 'Bruno', 'UTC');

    foreach ([$brisbane, $utc] as $member) {
        editTimeEntryFor($org, $member, editTimeProjectFor($org, $member, "Project {$member->id}"), '2026-11-04T11:00:00Z', '2026-11-04T12:00:00Z');
    }

    $rows = TodayReport::rows($owner);

    expect(TodayReport::rowOf($rows, $brisbane))
        ->toMatchArray(['date' => '2026-11-05', 'status' => 'not_started', 'workedSeconds' => 0])
        ->and(TodayReport::rowOf($rows, $utc))
        ->toMatchArray(['date' => '2026-11-04', 'status' => 'paused', 'workedSeconds' => 3600]);
});

test('today rolls over at the person local midnight', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-04T23:30:00Z'));

    $owner  = User::factory()->withOrganization()->create();
    $org    = $owner->currentOrganization;
    $member = TodayReport::member($org, 'Ana', 'UTC');

    editTimeEntryFor($org, $member, editTimeProjectFor($org, $member), '2026-11-04T22:00:00Z', '2026-11-04T23:00:00Z');

    expect(TodayReport::rowOf(TodayReport::rows($owner), $member)['workedSeconds'])->toBe(3600);

    $this->travelTo(CarbonImmutable::parse('2026-11-05T00:30:00Z'));

    expect(TodayReport::rowOf(TodayReport::rows($owner), $member))
        ->toMatchArray(['date' => '2026-11-05', 'status' => 'not_started', 'workedSeconds' => 0]);
});

test('an entry that starts exactly at the next local midnight belongs to the next day', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $org    = $owner->currentOrganization;
    $member = TodayReport::member($org, 'Ana', 'UTC');

    editTimeEntryFor($org, $member, editTimeProjectFor($org, $member), '2026-11-05T00:00:00Z', '2026-11-05T01:00:00Z');

    expect(TodayReport::rowOf(TodayReport::rows($owner), $member))
        ->toMatchArray(['workedSeconds' => 0, 'status' => 'not_started', 'bands' => []]);
});

test('an entry of no length draws no band', function (): void {
    $owner   = User::factory()->withOrganization()->create();
    $org     = $owner->currentOrganization;
    $member  = TodayReport::member($org, 'Ana');
    $project = editTimeProjectFor($org, $member);

    editTimeEntryFor($org, $member, $project, '2026-11-04T09:00:00Z', '2026-11-04T09:00:00Z');
    editTimeEntryFor($org, $member, $project, '2026-11-04T10:00:00Z', '2026-11-04T11:00:00Z');

    expect(TodayReport::rowOf(TodayReport::rows($owner), $member)['bands'])->toHaveCount(1);
});

test('an entry left with no counted time draws no band and does not start the day', function (): void {
    $owner   = User::factory()->withOrganization()->create();
    $org     = $owner->currentOrganization;
    $member  = TodayReport::member($org, 'Ana');
    $project = editTimeProjectFor($org, $member);

    editTimeEntryFor($org, $member, $project, '2026-11-04T08:00:00Z', '2026-11-04T09:00:00Z')->update(['tracked_seconds' => 0]);
    editTimeEntryFor($org, $member, $project, '2026-11-04T10:00:00Z', '2026-11-04T11:00:00Z');

    $row = TodayReport::rowOf(TodayReport::rows($owner), $member);

    expect($row['startedAt'])->toBe('2026-11-04T10:00:00.000Z')
        ->and($row['workedSeconds'])->toBe(3600)
        ->and($row['bands'])->toHaveCount(1)
        ->and($row['bands'][0]['startedAt'])->toBe('2026-11-04T10:00:00.000Z');
});

test('a running entry that has not counted any time yet still draws a band', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $org    = $owner->currentOrganization;
    $member = TodayReport::member($org, 'Ana');

    editTimeEntryFor($org, $member, editTimeProjectFor($org, $member), '2026-11-04T14:00:00Z', null);

    $row = TodayReport::rowOf(TodayReport::rows($owner), $member);

    expect($row['status'])->toBe('working')
        ->and($row['startedAt'])->toBe('2026-11-04T14:00:00.000Z')
        ->and($row['bands'])->toHaveCount(1)
        ->and($row['bands'][0]['startedAt'])->toBe('2026-11-04T14:00:00.000Z');
});
