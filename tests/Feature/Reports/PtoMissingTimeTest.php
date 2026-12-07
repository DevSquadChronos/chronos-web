<?php

declare(strict_types = 1);

use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Support\TodayReport;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-04T15:00:00Z'));
});

test('a person with a PTO and finished tracked time today is paused, not on time off', function (): void {
    $owner   = User::factory()->withOrganization()->create();
    $org     = $owner->currentOrganization;
    $member  = TodayReport::member($org, 'Dora');
    $project = editTimeProjectFor($org, $member);

    $org->run(fn() => TimeEntry::factory()->pto()->forUser($member->id)->create([
        'started_at' => '2026-11-04 00:00:00',
        'ended_at'   => '2026-11-04 08:00:00',
    ]));
    editTimeEntryFor($org, $member, $project, '2026-11-04T09:00:00Z', '2026-11-04T10:00:00Z');

    $row = TodayReport::rowOf(TodayReport::rows($owner), $member);

    expect($row['status'])->toBe('paused')
        ->and($row['pausedSince'])->toBe('2026-11-04T10:00:00.000Z');
});

test('a person with a PTO and a running entry today is working', function (): void {
    $owner   = User::factory()->withOrganization()->create();
    $org     = $owner->currentOrganization;
    $member  = TodayReport::member($org, 'Dora');
    $project = editTimeProjectFor($org, $member);

    $org->run(fn() => TimeEntry::factory()->pto()->forUser($member->id)->create([
        'started_at' => '2026-11-04 00:00:00',
        'ended_at'   => '2026-11-04 08:00:00',
    ]));
    editTimeEntryFor($org, $member, $project, '2026-11-04T13:00:00Z', null);

    expect(TodayReport::rowOf(TodayReport::rows($owner), $member)['status'])->toBe('working');
});
