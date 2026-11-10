<?php

declare(strict_types = 1);

use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Support\TodayReport;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-04T15:00:00Z'));
});

test('the expected end adds the breaks taken so far to the start plus eight hours', function (): void {
    $owner   = User::factory()->withOrganization()->create();
    $org     = $owner->currentOrganization;
    $member  = TodayReport::member($org, 'Ana');
    $project = editTimeProjectFor($org, $member);

    editTimeEntryFor($org, $member, $project, '2026-11-04T08:00:00Z', '2026-11-04T10:00:00Z');
    editTimeEntryFor($org, $member, $project, '2026-11-04T11:00:00Z', null);

    $row = TodayReport::rowOf(TodayReport::rows($owner), $member);

    expect($row['status'])->toBe('working')
        ->and($row['expectedEndAt'])->toBe('2026-11-04T17:00:00.000Z');
});

test('the expected end moves later while the person is paused', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $org    = $owner->currentOrganization;
    $member = TodayReport::member($org, 'Ana');

    editTimeEntryFor($org, $member, editTimeProjectFor($org, $member), '2026-11-04T08:00:00Z', '2026-11-04T10:00:00Z');

    $row = TodayReport::rowOf(TodayReport::rows($owner), $member);

    expect($row['status'])->toBe('paused')
        ->and($row['expectedEndAt'])->toBe('2026-11-04T21:00:00.000Z');
});

test('left today is the rest of an eight hour day', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $org    = $owner->currentOrganization;
    $member = TodayReport::member($org, 'Ana');

    editTimeEntryFor($org, $member, editTimeProjectFor($org, $member), '2026-11-04T08:00:00Z', '2026-11-04T13:30:00Z');

    expect(TodayReport::rowOf(TodayReport::rows($owner), $member)['leftSeconds'])->toBe(9000);
});

test('left today never goes below zero', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $org    = $owner->currentOrganization;
    $member = TodayReport::member($org, 'Ana');

    editTimeEntryFor($org, $member, editTimeProjectFor($org, $member), '2026-11-04T06:00:00Z', '2026-11-04T15:00:00Z');

    expect(TodayReport::rowOf(TodayReport::rows($owner), $member)['leftSeconds'])->toBe(0);
});

test('a PTO counts toward left today but not toward the start or the breaks', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $org    = $owner->currentOrganization;
    $member = TodayReport::member($org, 'Ana');

    $org->run(fn() => TimeEntry::factory()->pto()->forUser($member->id)->create([
        'started_at' => '2026-11-04 00:00:00',
        'ended_at'   => '2026-11-04 08:00:00',
    ]));
    editTimeEntryFor($org, $member, editTimeProjectFor($org, $member), '2026-11-04T09:00:00Z', '2026-11-04T10:00:00Z');

    $row = TodayReport::rowOf(TodayReport::rows($owner), $member);

    expect($row['startedAt'])->toBe('2026-11-04T09:00:00.000Z')
        ->and($row['expectedEndAt'])->toBe('2026-11-04T22:00:00.000Z')
        ->and($row['leftSeconds'])->toBe(0);
})->skip('Depends on DTT-222: needs PTO entries.');
