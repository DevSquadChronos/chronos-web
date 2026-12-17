<?php

declare(strict_types = 1);

use App\Enums\TimeEntryAdjustmentAction;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;

beforeEach(fn() => Notification::fake());

/** @param array<string, int> $secondsByDay day of November => seconds */
function summaryDays(Organization $organization, User $user, Project $project, array $secondsByDay, array $manualByDay = []): void
{
    foreach ($secondsByDay as $day => $seconds) {
        summaryTrack($organization, $user, $project, "2026-11-{$day} 09:00:00", $seconds);
    }

    foreach ($manualByDay as $day => $seconds) {
        summaryTrack($organization, $user, $project, "2026-11-{$day} 19:00:00", $seconds, manual: true);
    }
}

/** @return list<string> */
function summaryFlagsFor(User $admin, string $name): array
{
    summarySend();

    return summaryRows(summariesSentTo($admin)[0])[$name]['flags'];
}

test('a workday with no tracked time is flagged as no tracking', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');
    summaryDays($organization, $pia, $project, ['16' => 36000, '17' => 36000, '18' => 36000, '20' => 36000]);

    expect(summaryFlagsFor($admin, 'Pia Dev'))->toBe(['no-tracking']);
});

test('a full work week with an empty weekend raises no flag', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');
    summaryWorkWeek($organization, $pia, $project);

    expect(summaryFlagsFor($admin, 'Pia Dev'))->toBeEmpty();
});

test('a PTO workday is neither missing nor expected', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');
    summaryPto($organization, $pia, '2026-11-18');
    summaryDays($organization, $pia, $project, ['16' => 28800, '17' => 28800, '19' => 28800, '20' => 28800]);

    expect(summaryFlagsFor($admin, 'Pia Dev'))->toBeEmpty();
});

test('a personal target over 8h does not leave hours owed on a week with a day off', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');
    $organization->users()->updateExistingPivot($pia->id, ['default_target_minutes' => 540]);
    summaryPto($organization, $pia, '2026-11-18');
    summaryDays($organization, $pia, $project, ['16' => 28800, '17' => 28800, '19' => 28800, '20' => 28800]);

    summarySend();

    expect(summaryRows(summariesSentTo($admin)[0])['Pia Dev'])->toMatchArray(['targetSeconds' => 4 * 28800, 'flags' => []]);
});

test('workdays before joining are neither missing nor expected', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev', joinedOn: '2026-11-19');
    summaryDays($organization, $pia, $project, ['19' => 28800, '20' => 28800]);

    expect(summaryFlagsFor($admin, 'Pia Dev'))->toBeEmpty();
});

test('hours under 92% of the target are flagged as below target', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');
    summaryWorkWeek($organization, $pia, $project, 25200);

    expect(summaryFlagsFor($admin, 'Pia Dev'))->toBe(['below-target']);
});

test('hours at 95% of the target are within tolerance', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');
    summaryWorkWeek($organization, $pia, $project, 27360);

    expect(summaryFlagsFor($admin, 'Pia Dev'))->toBeEmpty();
});

test('a manual share above the Needs Attention limit is flagged as high manual time', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');
    summaryDays($organization, $pia, $project, ['16' => 28800, '17' => 28800, '18' => 28800, '19' => 28800, '20' => 10800], ['20' => 18000]);

    expect(summaryFlagsFor($admin, 'Pia Dev'))->toBe(['high-manual-time']);
});

test('a manual share at the limit is not flagged', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');
    summaryDays($organization, $pia, $project, ['16' => 28800, '17' => 28800, '18' => 28800, '19' => 28800, '20' => 14400], ['20' => 14400]);

    expect(summaryFlagsFor($admin, 'Pia Dev'))->toBeEmpty();
});

test('only the hours added by editing count as manual, like Needs Attention counts them', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');
    summaryDays($organization, $pia, $project, ['16' => 28800, '17' => 28800, '18' => 28800, '19' => 28800]);
    $entry = summaryTrack($organization, $pia, $project, '2026-11-20 09:00:00', 32400);
    $entry->update(['manually_adjusted_at' => now()]);
    $start = CarbonImmutable::parse('2026-11-20 09:00:00', 'America/Sao_Paulo')->utc();
    manualTimeAdjustment($organization, $entry, TimeEntryAdjustmentAction::Updated, [
        'before' => manualTimeSnapshot($start->toDateTimeString(), $start->addHours(8)->toDateTimeString(), $project->id),
        'after'  => manualTimeSnapshot($start->toDateTimeString(), $start->addHours(9)->toDateTimeString(), $project->id),
    ], '2026-11-21 12:00:00');

    expect(summaryFlagsFor($admin, 'Pia Dev'))->toBeEmpty();
});

test('someone with no time at all is missing and below target, but has no manual share', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    summaryMember($organization, 'Ivy Idle');
    summaryWorkWeek($organization, summaryMember($organization, 'Pia Dev'), $project);

    expect(summaryFlagsFor($admin, 'Ivy Idle'))->toBe(['no-tracking', 'below-target']);
});

test('one row can carry every flag', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');
    summaryDays($organization, $pia, $project, ['16' => 25200, '17' => 25200, '18' => 25200, '20' => 10800], ['20' => 14400]);

    expect(summaryFlagsFor($admin, 'Pia Dev'))->toBe(['no-tracking', 'below-target', 'high-manual-time']);
});

test('flagged people come first, then everyone by name', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    summaryWorkWeek($organization, $admin, $project);
    $ann = summaryMember($organization, 'Ann Steady');
    $zed = summaryMember($organization, 'Zed Short');
    $bob = summaryMember($organization, 'bob Short');
    summaryWorkWeek($organization, $ann, $project);
    summaryWorkWeek($organization, $zed, $project, 3600);
    summaryWorkWeek($organization, $bob, $project, 3600);

    summarySend();

    $summary = summariesSentTo($admin)[0];

    expect(array_keys(summaryRows($summary)))->toBe(['bob Short', 'Zed Short', 'Ada Admin', 'Ann Steady'])
        ->and($summary->toMail($admin)->subject)->toBe("{$organization->name} last week: 2 people need attention");
});

test('the people who need attention most come first: most flags, then the biggest gap to target', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    summaryWorkWeek($organization, $admin, $project);
    summaryMember($organization, 'Ivy Idle');
    summaryWorkWeek($organization, summaryMember($organization, 'Zed Close'), $project, 21600);
    summaryWorkWeek($organization, summaryMember($organization, 'Pat Far'), $project, 3600);

    summarySend();

    expect(array_keys(summaryRows(summariesSentTo($admin)[0])))->toBe(['Ivy Idle', 'Pat Far', 'Zed Close', 'Ada Admin']);
});

test('a week with nobody flagged reads as everyone on track', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    summaryWorkWeek($organization, $admin, $project);

    summarySend();

    $mail = summariesSentTo($admin)[0]->toMail($admin);

    expect($mail->subject)->toBe("{$organization->name} last week")
        ->and((string) $mail->render())->toContain('Everyone is on track');
});
