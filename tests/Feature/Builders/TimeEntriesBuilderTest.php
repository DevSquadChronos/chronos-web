<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;

test('ptoOnLocalDay finds the PTO starting at local midnight and ignores the previous and next local day PTO and other entries', function (): void {
    $organization = Organization::factory()->create();
    $member       = User::factory()->create();
    $localDay     = CarbonImmutable::parse('2026-09-15 00:00:00', 'America/Sao_Paulo');

    [$sameDayPto] = $organization->run(fn() => [
        TimeEntry::factory()->pto()->forUser($member->id)->create([
            'started_at' => '2026-09-15 03:00:00',
            'ended_at'   => '2026-09-15 11:00:00',
        ]),
        TimeEntry::factory()->pto()->forUser($member->id)->create([
            'started_at' => '2026-09-15 02:59:59',
            'ended_at'   => '2026-09-15 10:59:59',
        ]),
        TimeEntry::factory()->pto()->forUser($member->id)->create([
            'started_at' => '2026-09-16 03:00:00',
            'ended_at'   => '2026-09-16 11:00:00',
        ]),
        TimeEntry::factory()->forUser($member->id)->create([
            'started_at' => '2026-09-15 12:00:00',
            'ended_at'   => '2026-09-15 13:00:00',
        ]),
    ]);

    $found = $organization->run(fn() => TimeEntry::query()->ptoOnLocalDay($member->id, $localDay)->pluck('id')->all());

    expect($found)->toBe([$sameDayPto->id]);
});

test('ptoOnLocalDay ignores the PTO of another member on the same day', function (): void {
    $organization = Organization::factory()->create();
    $member       = User::factory()->create();
    $other        = User::factory()->create();

    $organization->run(fn() => TimeEntry::factory()->pto()->forUser($other->id)->create([
        'started_at' => '2026-09-15 03:00:00',
        'ended_at'   => '2026-09-15 11:00:00',
    ]));

    $exists = $organization->run(fn() => TimeEntry::query()
        ->ptoOnLocalDay($member->id, CarbonImmutable::parse('2026-09-15 00:00:00', 'America/Sao_Paulo'))
        ->exists());

    expect($exists)->toBeFalse();
});

test('startedBetween includes an entry starting at from and excludes one starting at to', function (): void {
    $organization = Organization::factory()->create();
    $member       = User::factory()->create();
    $from         = CarbonImmutable::parse('2026-09-15 00:00:00', 'America/Sao_Paulo');
    $to           = $from->addDay();

    [$startingAtFrom] = $organization->run(fn() => [
        TimeEntry::factory()->forUser($member->id)->create([
            'started_at' => $from,
            'ended_at'   => $from->addHour(),
        ]),
        TimeEntry::factory()->forUser($member->id)->create([
            'started_at' => $to,
            'ended_at'   => $to->addHour(),
        ]),
    ]);

    $found = $organization->run(fn() => TimeEntry::query()->startedBetween($from, $to)->pluck('id')->all());

    expect($found)->toBe([$startingAtFrom->id]);
});
