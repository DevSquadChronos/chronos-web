<?php

declare(strict_types = 1);

use App\Actions\TeamSummary\BuildWeeklyTeamSummary;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(fn() => Notification::fake());

test('admins get last week\'s summary on Monday at 07:00 in the organization\'s time zone', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');

    summaryTrack($organization, $pia, $project, '2026-11-17 09:00:00', 28800);
    summaryTrack($organization, $pia, $project, '2026-11-15 22:00:00', 3600);
    summaryTrack($organization, $pia, $project, '2026-11-23 06:00:00', 3600);

    summarySend();

    $sent = summariesSentTo($admin);

    expect($sent)->toHaveCount(1)
        ->and($sent[0]->organizationName)->toBe($organization->name)
        ->and($sent[0]->weekLabel())->toBe('Mon, Nov 16 – Sun, Nov 22')
        ->and($sent[0]->role)->toBe(DefaultOrganizationRoles::ADMIN)
        ->and($sent[0]->reportsUrl)->toBe(route('reports.index', [
            'organization' => $organization->slug,
            'period'       => 'range',
            'start'        => '2026-11-16',
            'end'          => '2026-11-22',
            'tab'          => 'overview',
        ]))
        ->and(summaryRows($sent[0])['Pia Dev']['trackedSeconds'])->toBe(28800);
});

test('nothing is sent before 07:00 on Monday', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization(now: '2026-11-23 06:45:00');

    summaryWorkWeek($organization, summaryMember($organization, 'Pia Dev'), $project);

    summarySend();

    Notification::assertNothingSentTo($admin);
});

test('a run later on Monday still sends the week that was missed at 07:00', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization(now: '2026-11-23 09:30:00');

    summaryWorkWeek($organization, summaryMember($organization, 'Pia Dev'), $project);

    summarySend();

    expect(summariesSentTo($admin))->toHaveCount(1);
});

test('nothing is sent on other days of the week', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization(now: '2026-11-24 07:00:00');

    summaryWorkWeek($organization, summaryMember($organization, 'Pia Dev'), $project);

    summarySend();

    Notification::assertNothingSentTo($admin);
});

test('half-hour time zones get the summary at their own 07:00', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization('Asia/Kolkata');

    summaryWorkWeek($organization, summaryMember($organization, 'Pia Dev'), $project);

    summarySend();

    expect(summariesSentTo($admin))->toHaveCount(1);
});

test('running again in the same week does not send a second email', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    summaryWorkWeek($organization, summaryMember($organization, 'Pia Dev'), $project);

    summarySend();
    test()->travel(15)->minutes();
    summarySend();

    expect(summariesSentTo($admin))->toHaveCount(1);
});

test('owners and admins get it, members and deactivated admins do not', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    $owner   = summaryMember($organization, 'Olivia Owner', DefaultOrganizationRoles::OWNER);
    $pia     = summaryMember($organization, 'Pia Dev');
    $retired = summaryMember($organization, 'Rita Retired', DefaultOrganizationRoles::ADMIN);

    DB::table('organization_user')
        ->where('organization_id', $organization->id)
        ->where('user_id', $retired->id)
        ->update(['deactivated_at' => now()]);

    summaryWorkWeek($organization, $pia, $project);

    summarySend();

    expect(summariesSentTo($admin))->toHaveCount(1)
        ->and(summariesSentTo($admin)[0]->role)->toBe(DefaultOrganizationRoles::ADMIN)
        ->and(summariesSentTo($owner))->toHaveCount(1)
        ->and((string) summariesSentTo($owner)[0]->toMail($owner)->render())->toMatch('#because you(\'|&\#0?39;)re the owner of#')
        ->and(summariesSentTo($pia))->toBeEmpty()
        ->and(summariesSentTo($retired))->toBeEmpty()
        ->and(array_keys(summaryRows(summariesSentTo($admin)[0])))->not->toContain('Rita Retired');
});

test('rows list every active member with all their hours, manual time included', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    $zoe = summaryMember($organization, 'Zoe Ux');
    $bob = summaryMember($organization, 'bob Backend');

    summaryTrack($organization, $zoe, $project, '2026-11-17 09:00:00', 3600);
    summaryTrack($organization, $zoe, $project, '2026-11-18 09:00:00', 1800, manual: true);
    summaryTrack($organization, $bob, $project, '2026-11-21 10:00:00', 600);

    summarySend();

    $rows = summaryRows(summariesSentTo($admin)[0]);

    expect(array_keys($rows))->toEqualCanonicalizing(['Ada Admin', 'bob Backend', 'Zoe Ux'])
        ->and($rows['Zoe Ux']['trackedSeconds'])->toBe(5400)
        ->and($rows['bob Backend']['trackedSeconds'])->toBe(600)
        ->and($rows['Zoe Ux']['targetSeconds'])->toBe(5 * 28800);
});

test('accented names sort the way the database sorts them', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    foreach (['Zoe Ux', 'Érica Dev', 'Álvaro Ops'] as $name) {
        summaryWorkWeek($organization, summaryMember($organization, $name), $project);
    }

    summaryWorkWeek($organization, $admin, $project);

    summarySend();

    expect(array_keys(summaryRows(summariesSentTo($admin)[0])))->toBe(['Ada Admin', 'Álvaro Ops', 'Érica Dev', 'Zoe Ux']);
});

test('once everyone has been handled, later runs that Monday do not rebuild the summary', function (): void {
    ['organization' => $organization, 'project' => $project] = summaryOrganization();

    summaryWorkWeek($organization, summaryMember($organization, 'Pia Dev'), $project);

    $real = app(BuildWeeklyTeamSummary::class);
    $spy  = Mockery::mock(BuildWeeklyTeamSummary::class);
    $spy->shouldReceive('handle')->once()->andReturnUsing(fn(mixed ...$arguments) => $real->handle(...$arguments));
    app()->instance(BuildWeeklyTeamSummary::class, $spy);

    summarySend();
    test()->travel(15)->minutes();
    summarySend();
});

test('each row carries the previous week\'s hours and the meeting and idle time of the week', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    $pia     = summaryMember($organization, 'Pia Dev');
    $session = reportsSession($organization, $pia, $project);
    summaryTrack($organization, $pia, $project, '2026-11-17 09:00:00', 7200);
    summaryTrack($organization, $pia, $project, '2026-11-10 09:00:00', 1800);
    reportsMeetingSamples($organization, $session, CarbonImmutable::parse('2026-11-17 09:10:00', 'America/Sao_Paulo')->utc()->toDateTimeString(), 3);
    reportsSamples($organization, $session, CarbonImmutable::parse('2026-11-17 09:30:00', 'America/Sao_Paulo')->utc()->toDateTimeString(), 0, 0, 2);

    summarySend();

    $row = collect(summariesSentTo($admin)[0]->rows)->firstWhere('name', 'Pia Dev');

    expect($row->previousSeconds)->toBe(1800)
        ->and($row->meetingSeconds)->toBeGreaterThan(0)
        ->and($row->idleSeconds)->toBeGreaterThan(0);
});
