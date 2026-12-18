<?php

declare(strict_types = 1);

use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Support\TodayReport;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-04T15:00:00Z'));
});

test('a person with a running entry is working now', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $member = TodayReport::member($owner->currentOrganization, 'Bruno');

    editTimeEntryFor($owner->currentOrganization, $member, editTimeProjectFor($owner->currentOrganization, $member), '2026-11-04T13:00:00Z', null);

    $row = TodayReport::rowOf(TodayReport::rows($owner), $member);

    expect($row['status'])->toBe('working')
        ->and($row['startedAt'])->toBe('2026-11-04T13:00:00.000Z')
        ->and($row['pausedSince'])->toBeNull();
});

test('a person who paused shows the time the pause began', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $member = TodayReport::member($owner->currentOrganization, 'Ana');

    editTimeEntryFor($owner->currentOrganization, $member, editTimeProjectFor($owner->currentOrganization, $member), '2026-11-04T09:00:00Z', '2026-11-04T11:30:00Z');

    $row = TodayReport::rowOf(TodayReport::rows($owner), $member);

    expect($row['status'])->toBe('paused')
        ->and($row['pausedSince'])->toBe('2026-11-04T11:30:00.000Z');
});

test('a person who worked and stopped for the day is shown as paused since their last end', function (): void {
    $owner   = User::factory()->withOrganization()->create();
    $member  = TodayReport::member($owner->currentOrganization, 'Ana');
    $project = editTimeProjectFor($owner->currentOrganization, $member);

    editTimeEntryFor($owner->currentOrganization, $member, $project, '2026-11-04T08:00:00Z', '2026-11-04T10:00:00Z');
    editTimeEntryFor($owner->currentOrganization, $member, $project, '2026-11-04T11:00:00Z', '2026-11-04T12:00:00Z');

    $row = TodayReport::rowOf(TodayReport::rows($owner), $member);

    expect($row['status'])->toBe('paused')
        ->and($row['pausedSince'])->toBe('2026-11-04T12:00:00.000Z');
});

test('a person with no time today has not started', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $member = TodayReport::member($owner->currentOrganization, 'Caio');

    $row = TodayReport::rowOf(TodayReport::rows($owner), $member);

    expect($row['status'])->toBe('not_started')
        ->and($row['startedAt'])->toBeNull()
        ->and($row['expectedEndAt'])->toBeNull()
        ->and($row['workedSeconds'])->toBe(0)
        ->and($row['leftSeconds'])->toBe(28800)
        ->and($row['bands'])->toBe([]);
});

test('a person with a PTO and no tracked time is on time off', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $member = TodayReport::member($owner->currentOrganization, 'Dora');

    $owner->currentOrganization->run(fn() => TimeEntry::factory()->pto()->forUser($member->id)->create([
        'started_at' => '2026-11-04 00:00:00',
        'ended_at'   => '2026-11-04 08:00:00',
    ]));

    $row = TodayReport::rowOf(TodayReport::rows($owner), $member);

    expect($row['status'])->toBe('time_off')
        ->and($row['workedSeconds'])->toBe(28800)
        ->and($row['leftSeconds'])->toBe(0)
        ->and($row['startedAt'])->toBeNull()
        ->and($row['bands'][0]['label'])->toBe('PTO');
});

test('a part-day PTO with no tracked time is not time off and still shows its band', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $member = TodayReport::member($owner->currentOrganization, 'Dora');

    $owner->currentOrganization->run(fn() => TimeEntry::factory()->pto()->forUser($member->id)->create([
        'started_at'       => '2026-11-04 13:00:00',
        'ended_at'         => '2026-11-04 17:00:00',
        'captured_seconds' => 4 * 3600,
        'tracked_seconds'  => 4 * 3600,
    ]));

    $row = TodayReport::rowOf(TodayReport::rows($owner), $member);

    expect($row['status'])->toBe('not_started')
        ->and($row['workedSeconds'])->toBe(14400)
        ->and($row['bands'])->toHaveCount(1)
        ->and($row['bands'][0]['isPto'])->toBeTrue();
});

test('a manually adjusted entry with nothing added by hand has no manual time on its band', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $member = TodayReport::member($owner->currentOrganization, 'Dora');

    $owner->currentOrganization->run(fn() => TimeEntry::factory()->manuallyAdjusted()->forUser($member->id)->create([
        'started_at'       => '2026-11-04 13:00:00',
        'ended_at'         => '2026-11-04 14:00:00',
        'captured_seconds' => 3600,
        'tracked_seconds'  => 3600,
    ]));

    $row = TodayReport::rowOf(TodayReport::rows($owner), $member);

    expect($row['bands'])->toHaveCount(1)
        ->and($row['bands'][0]['manualSpans'])->toBe([])
        ->and($row['bands'][0]['isPto'])->toBeFalse();
});

test('an edited entry carries only the stretch added by hand on its band', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $member = TodayReport::member($owner->currentOrganization, 'Dora');
    $entry  = editTimeEntryFor($owner->currentOrganization, $member, editTimeProjectFor($owner->currentOrganization, $member), '2026-11-04T10:00:00Z', '2026-11-04T12:00:00Z');

    editTimeEdit($owner->currentOrganization, $entry, $owner, '2026-11-04T10:00:00Z', '2026-11-04T12:15:00Z');

    expect(TodayReport::rowOf(TodayReport::rows($owner), $member)['bands'][0]['manualSpans'])->toBe([
        ['startedAt' => '2026-11-04T12:00:00.000Z', 'endedAt' => '2026-11-04T12:15:00.000Z'],
    ]);
});

test('working and paused people come first, then not started, then time off', function (): void {
    $owner   = User::factory()->withOrganization()->create(['name' => 'Zelda']);
    $org     = $owner->currentOrganization;
    $ana     = TodayReport::member($org, 'Ana');
    $bruno   = TodayReport::member($org, 'Bruno');
    $caio    = TodayReport::member($org, 'Caio');
    $dora    = TodayReport::member($org, 'Dora');
    $project = editTimeProjectFor($org, $ana);

    editTimeEntryFor($org, $ana, $project, '2026-11-04T09:00:00Z', '2026-11-04T10:00:00Z');
    editTimeEntryFor($org, $bruno, $project, '2026-11-04T13:00:00Z', null);
    $org->run(fn() => TimeEntry::factory()->pto()->forUser($dora->id)->create([
        'started_at' => '2026-11-04 00:00:00',
        'ended_at'   => '2026-11-04 08:00:00',
    ]));

    expect(collect(TodayReport::rows($owner))->pluck('userId')->all())
        ->toBe([$ana->id, $bruno->id, $caio->id, $owner->id, $dora->id]);
});

test('a deactivated member is not listed', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $member = TodayReport::member($owner->currentOrganization, 'Ana');

    $owner->currentOrganization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    expect(collect(TodayReport::rows($owner))->pluck('userId')->all())->not->toContain($member->id);
});

test('a PTO that ended exactly at local midnight is not time off today', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $member = TodayReport::member($owner->currentOrganization, 'Dora');

    $owner->currentOrganization->run(fn() => TimeEntry::factory()->pto()->forUser($member->id)->create([
        'started_at' => '2026-11-03 16:00:00',
        'ended_at'   => '2026-11-04 00:00:00',
    ]));

    expect(TodayReport::rowOf(TodayReport::rows($owner), $member))
        ->toMatchArray(['status' => 'not_started', 'bands' => []]);
});
