<?php

declare(strict_types = 1);

use App\Actions\ActivitySummary\SummarizeActivitySlots;
use App\Enums\MeetingApp;
use App\Models\Activity;
use App\Models\ActivitySlot;
use App\Models\Organization;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * @param array<int, int> $userIds
 */
function summarizeSlots(Organization $organization, array $userIds, string $from = '2026-10-19 00:00:00', string $to = '2026-10-26 00:00:00'): void
{
    $organization->run(fn() => app(SummarizeActivitySlots::class)->handle(
        $organization,
        $userIds,
        CarbonImmutable::parse($from, 'UTC'),
        CarbonImmutable::parse($to, 'UTC'),
    ));
}

/** @return list<array<string, mixed>> */
function slotRows(Organization $organization, User $person): array
{
    return $organization->run(fn() => ActivitySlot::query()
        ->where('user_id', $person->id)
        ->orderBy('slot_start')
        ->orderBy('covering_projects')
        ->get()
        ->map(fn(ActivitySlot $slot) => [
            'slot'      => $slot->slot_start->format('H:i'),
            'project'   => $slot->project_id,
            'covered'   => $slot->covered,
            'covering'  => $slot->covering_projects,
            'in_period' => $slot->in_timer_period,
            'samples'   => $slot->samples,
            'activity'  => $slot->activity_sum,
            'idle'      => $slot->idle_units,
            'zero'      => $slot->zero_samples,
            'meeting'   => $slot->meeting_samples,
        ])
        ->all());
}

test('samples are grouped into 5-minute UTC slots with their activity, idle units and fully idle samples', function (): void {
    ['organization' => $organization, 'project' => $apollo] = reportsOrganization();
    $person                                                 = reportsMember($organization, 'Sam Slots');
    $session                                                = baselineSession($organization, $person, $apollo);

    trackActivity($session, '2026-10-20 10:00', 7, 60);
    untrackedActivity($session, '2026-10-20 10:07', 1, 0);
    trackTimeEntry($session, '2026-10-20 10:07', 1);

    summarizeSlots($organization, [$person->id]);

    expect(slotRows($organization, $person))->toBe([
        ['slot' => '10:00', 'project' => $apollo->id, 'covered' => true, 'covering' => ",{$apollo->id},", 'in_period' => true, 'samples' => 5, 'activity' => 300, 'idle' => 200, 'zero' => 0, 'meeting' => 0],
        ['slot' => '10:05', 'project' => $apollo->id, 'covered' => true, 'covering' => ",{$apollo->id},", 'in_period' => true, 'samples' => 3, 'activity' => 120, 'idle' => 180, 'zero' => 1, 'meeting' => 0],
    ]);
});

test('samples captured during a meeting count as activity and meeting time, never as idle', function (): void {
    ['organization' => $organization, 'project' => $apollo] = reportsOrganization();
    $person                                                 = reportsMember($organization, 'Sam Slots');
    $session                                                = baselineSession($organization, $person, $apollo);

    trackActivity($session, '2026-10-20 10:00', 5, 0);
    $organization->run(fn() => Activity::query()->where('captured_at', '>=', '2026-10-20 10:02:00')->update(['meeting_app' => MeetingApp::Zoom]));

    summarizeSlots($organization, [$person->id]);

    expect(slotRows($organization, $person))->toBe([
        ['slot' => '10:00', 'project' => $apollo->id, 'covered' => true, 'covering' => ",{$apollo->id},", 'in_period' => true, 'samples' => 5, 'activity' => 0, 'idle' => 200, 'zero' => 2, 'meeting' => 3],
    ]);
});

test('coverage records the project of the entry covering each sample, time off as no project, and nothing outside entries', function (): void {
    ['organization' => $organization, 'project' => $apollo] = reportsOrganization();
    $zeus                                                   = $organization->run(fn() => Project::factory()->create(['name' => 'Zeus']));
    $person                                                 = reportsMember($organization, 'Sam Slots');
    $session                                                = baselineSession($organization, $person, $apollo);

    untrackedActivity($session, '2026-10-20 09:00', 5, 50);
    reportsTrack($organization, $person, $zeus, '2026-10-20 09:00:00', 300);

    untrackedActivity($session, '2026-10-20 10:00', 5, 50);
    $organization->run(function () use ($person): void {
        $timeOff = TimeEntry::factory()->pto()->create(['user_id' => $person->id, 'started_at' => CarbonImmutable::parse('2026-10-20 10:00:00')]);
        $timeOff->forceFill(['started_at' => '2026-10-20 10:00:00', 'ended_at' => '2026-10-20 10:05:00'])->save();
    });

    untrackedActivity($session, '2026-10-20 11:00', 5, 50);

    summarizeSlots($organization, [$person->id]);

    expect(array_map(fn(array $row) => [$row['slot'], $row['covered'], $row['covering'], $row['in_period']], slotRows($organization, $person)))->toBe([
        ['09:00', true, ",{$zeus->id},", false],
        ['10:00', true, ',0,', false],
        ['11:00', false, '', false],
    ]);
});

test('a sample under overlapping entries is covered by every one of their projects, and by one again once the other ends', function (): void {
    ['organization' => $organization, 'project' => $apollo] = reportsOrganization();
    $zeus                                                   = $organization->run(fn() => Project::factory()->create(['name' => 'Zeus']));
    $person                                                 = reportsMember($organization, 'Sam Slots');
    $session                                                = baselineSession($organization, $person, $apollo);

    untrackedActivity($session, '2026-10-20 10:00', 15, 50);
    reportsTrack($organization, $person, $apollo, '2026-10-20 10:00:00', 900);
    reportsTrack($organization, $person, $zeus, '2026-10-20 10:05:00', 300);

    summarizeSlots($organization, [$person->id]);

    [$first, $second] = $apollo->id < $zeus->id ? [$apollo->id, $zeus->id] : [$zeus->id, $apollo->id];

    expect(array_map(fn(array $row) => [$row['slot'], $row['covering'], $row['samples']], slotRows($organization, $person)))->toBe([
        ['10:00', ",{$apollo->id},", 5],
        ['10:05', ",{$first},{$second},", 5],
        ['10:10', ",{$apollo->id},", 5],
    ]);
});

test('soft-deleted entries cover nothing and a running entry covers everything after its start', function (): void {
    ['organization' => $organization, 'project' => $apollo] = reportsOrganization();
    $person                                                 = reportsMember($organization, 'Sam Slots');
    $session                                                = baselineSession($organization, $person, $apollo);

    untrackedActivity($session, '2026-10-20 09:00', 5, 50);
    $deleted = userDashboardEntry($organization, $person, CarbonImmutable::parse('2026-10-20 09:00:00'), 300, ['project_id' => $apollo->id]);
    $organization->run(fn() => $deleted->delete());

    untrackedActivity($session, '2026-10-25 22:00', 5, 50);
    reportsTrack($organization, $person, $apollo, '2026-10-25 21:00:00', 600, ['ended_at' => null]);

    summarizeSlots($organization, [$person->id]);

    expect(array_map(fn(array $row) => [$row['slot'], $row['covered']], slotRows($organization, $person)))->toBe([
        ['09:00', false],
        ['22:00', true],
    ]);
});

test('summarizing again is idempotent and only touches the range and people asked for', function (): void {
    ['organization' => $organization, 'project' => $apollo] = reportsOrganization();
    $person                                                 = reportsMember($organization, 'Sam Slots');
    $other                                                  = reportsMember($organization, 'Olga Other');

    trackActivity(baselineSession($organization, $person, $apollo), '2026-10-20 10:00', 10, 70);
    trackActivity(baselineSession($organization, $person, $apollo), '2026-10-22 10:00', 10, 70);
    trackActivity(baselineSession($organization, $other, $apollo), '2026-10-20 10:00', 10, 70);

    summarizeSlots($organization, [$person->id, $other->id]);
    $before = [slotRows($organization, $person), slotRows($organization, $other)];

    DB::table('activities')->where('captured_at', '>=', '2026-10-22 00:00:00')->update(['mouse_activity_percent' => 10, 'keyboard_activity_percent' => 10]);
    summarizeSlots($organization, [$person->id], '2026-10-20 00:00:00', '2026-10-21 00:00:00');
    summarizeSlots($organization, [$person->id], '2026-10-20 00:00:00', '2026-10-21 00:00:00');

    expect([slotRows($organization, $person), slotRows($organization, $other)])->toBe($before);
});
