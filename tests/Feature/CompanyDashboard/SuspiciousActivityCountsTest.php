<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\SuspiciousActivityEvent;
use App\Models\SuspiciousActivityOccurrence;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-05 12:00:00', 'UTC'));
});

function seedSuspiciousEvent(Organization $organization, User $user, string $state, string $startedAt, int $count = 1, array $attributes = []): void
{
    $organization->run(fn() => SuspiciousActivityEvent::factory()
        ->count($count)
        ->by($user)
        ->{$state}()
        ->at(CarbonImmutable::parse($startedAt, 'UTC'))
        ->create($attributes));
}

/**
 * One artificial-activity trigger with the window of input the desktop app judged artificial, as the app reports it.
 *
 * @param array<string, string> $details
 */
function seedArtificialTrigger(Organization $organization, User $user, string $occurredAt, ?int $windowSeconds, array $details = ['signal' => 'pointer_jiggle']): void
{
    $organization->run(function () use ($user, $occurredAt, $windowSeconds, $details): void {
        $at    = CarbonImmutable::parse($occurredAt, 'UTC');
        $event = SuspiciousActivityEvent::factory()->by($user)->artificialActivity()->at($at)->create();

        SuspiciousActivityOccurrence::factory()->create([
            'suspicious_activity_event_id' => $event->id,
            'occurred_at'                  => $at,
            'details'                      => $windowSeconds === null ? $details : [...$details, 'window_seconds' => (string) $windowSeconds],
        ]);
    });
}

test('counts suspicious commands that started in the period', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    seedSuspiciousEvent($organization, $member, 'suspiciousCommand', '2026-11-03 10:00:00', 2);
    seedSuspiciousEvent($organization, $member, 'suspiciousCommand', '2026-11-04 10:00:00', attributes: ['occurrences' => 5]);
    seedSuspiciousEvent($organization, $member, 'suspiciousCommand', '2026-10-31 23:59:00');
    seedSuspiciousEvent($organization, $member, 'artificialActivity', '2026-11-02 09:00:00');
    seedSuspiciousEvent($organization, $member, 'gitRemoteChanged', '2026-11-03 10:00:00');
    seedSuspiciousEvent($organization, $member, 'externalDevice', '2026-11-03 10:00:00');

    expect(companyDashboardSlot($owner, 'risk')['suspiciousCommands']['count'])->toBe(3);
});

test('counts suspicious commands whatever their review status', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member, $owner): void {
        $at = CarbonImmutable::parse('2026-11-03 10:00:00', 'UTC');
        SuspiciousActivityEvent::factory()->by($member)->suspiciousCommand()->at($at)->reviewed($owner)->create();
        SuspiciousActivityEvent::factory()->by($member)->suspiciousCommand()->at($at)->dismissed($owner)->create();
    });

    expect(companyDashboardSlot($owner, 'risk')['suspiciousCommands']['count'])->toBe(2);
});

test('shows artificial activity as a share of the tracked time in the period', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    // 10 hours tracked, 1152 seconds of artificial activity in the period (windows, plus a reported duration): 3.2%.
    userDashboardEntry($organization, $member, CarbonImmutable::parse('2026-11-03 08:00', 'UTC'), 10 * 3600);

    foreach (range(0, 15) as $minute) {
        seedArtificialTrigger($organization, $member, sprintf('2026-11-03 09:%02d:00', $minute), 60);
    }
    seedArtificialTrigger($organization, $member, '2026-11-03 11:00:00', null, ['duration_seconds' => '192']);
    seedArtificialTrigger($organization, $member, '2026-11-03 12:00:00', null);
    seedArtificialTrigger($organization, $member, '2026-10-31 12:00:00', 5000);

    expect(companyDashboardSlot($owner, 'risk')['suspiciousActivityPatterns']['percent'])->toEqual(3.2);
});

test('caps artificial activity at each person\'s tracked time', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $jiggler      = activeMemberOf($organization);
    $worker       = activeMemberOf($organization);

    // The jiggler ran for 2 hours but only 1 hour was tracked; the worker tracked 1 hour cleanly.
    userDashboardEntry($organization, $jiggler, CarbonImmutable::parse('2026-11-03 08:00', 'UTC'), 3600);
    userDashboardEntry($organization, $worker, CarbonImmutable::parse('2026-11-03 08:00', 'UTC'), 3600);
    seedArtificialTrigger($organization, $jiggler, '2026-11-03 08:30:00', 7200);

    expect(companyDashboardSlot($owner, 'risk')['suspiciousActivityPatterns']['percent'])->toEqual(50.0);
});

test('leaves time off out of the tracked time artificial activity is measured against', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    // 1 hour worked plus 8 hours of time off; 30 minutes of artificial activity is half the worked time.
    userDashboardEntry($organization, $member, CarbonImmutable::parse('2026-11-03 08:00', 'UTC'), 3600);
    reportsPto($organization, $member, '2026-11-04 08:00:00');
    seedArtificialTrigger($organization, $member, '2026-11-03 08:30:00', 1800);

    expect(companyDashboardSlot($owner, 'risk')['suspiciousActivityPatterns']['percent'])->toEqual(50.0);
});

test('shows zero when nothing happened in the period', function (): void {
    $owner = User::factory()->withOrganization()->create();
    activeMemberOf($owner->currentOrganization);

    $risk = companyDashboardSlot($owner, 'risk');

    expect($risk['suspiciousCommands']['count'])->toBe(0)
        ->and($risk['suspiciousActivityPatterns']['percent'])->toEqual(0.0);
});

test('follows the selected period and team', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $developer    = activeMemberOf($organization);
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);

    seedSuspiciousEvent($organization, $developer, 'suspiciousCommand', '2026-11-05 09:00:00');
    seedSuspiciousEvent($organization, $developer, 'suspiciousCommand', '2026-11-02 09:00:00');
    seedSuspiciousEvent($organization, $manager, 'suspiciousCommand', '2026-11-05 10:00:00');
    userDashboardEntry($organization, $developer, CarbonImmutable::parse('2026-11-02 08:00', 'UTC'), 3600);
    userDashboardEntry($organization, $manager, CarbonImmutable::parse('2026-11-02 08:00', 'UTC'), 3600);
    seedArtificialTrigger($organization, $manager, '2026-11-02 10:00:00', 1800);

    $month = companyDashboardSlot($owner, 'risk');
    $today = companyDashboardSlot($owner, 'risk', ['period' => 'today']);
    $team  = companyDashboardSlot($owner, 'risk', ['role' => DefaultOrganizationRoles::MEMBER]);

    expect($month['suspiciousCommands']['count'])->toBe(3)
        ->and($month['suspiciousActivityPatterns']['percent'])->toEqual(25.0)
        ->and($today['suspiciousCommands']['count'])->toBe(2)
        ->and($today['suspiciousActivityPatterns']['percent'])->toEqual(0.0)
        ->and($team['suspiciousCommands']['count'])->toBe(2)
        ->and($team['suspiciousActivityPatterns']['percent'])->toEqual(0.0);
});

test('suspicious commands match the suspicious activity report for the same period and team', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $developer    = activeMemberOf($organization);
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);

    seedSuspiciousEvent($organization, $developer, 'suspiciousCommand', '2026-11-02 09:00:00', 3);
    seedSuspiciousEvent($organization, $developer, 'artificialActivity', '2026-11-03 09:00:00', 2);
    seedSuspiciousEvent($organization, $developer, 'gitRemoteChanged', '2026-11-03 09:00:00');
    seedSuspiciousEvent($organization, $manager, 'suspiciousCommand', '2026-11-04 09:00:00');
    seedSuspiciousEvent($organization, $manager, 'artificialActivity', '2026-10-30 09:00:00');

    foreach ([null, DefaultOrganizationRoles::MEMBER] as $role) {
        $risk   = companyDashboardSlot($owner, 'risk', array_filter(['role' => $role]));
        $report = reportsSlot($owner, 'suspiciousActivity', array_filter(['tab' => 'suspicious-activity', 'period' => 'this-month', 'team' => $role]));
        $totals = collect($report['patterns'])->pluck('count', 'pattern');

        expect($risk['suspiciousCommands']['count'])->toBe($totals['suspicious_command']);
    }
});

test('still counts a deactivated member, whom the report leaves out', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $gone         = activeMemberOf($organization);

    seedSuspiciousEvent($organization, $gone, 'suspiciousCommand', '2026-11-02 09:00:00');
    $organization->users()->updateExistingPivot($gone->id, ['deactivated_at' => now()]);

    $report = reportsSlot($owner, 'suspiciousActivity', ['tab' => 'suspicious-activity', 'period' => 'this-month']);

    expect(companyDashboardSlot($owner, 'risk')['suspiciousCommands']['count'])->toBe(1)
        ->and(collect($report['patterns'])->pluck('count', 'pattern')['suspicious_command'])->toBe(0);
});
