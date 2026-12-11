<?php

declare(strict_types = 1);

use App\Models\Activity;
use App\Models\Organization;
use App\Models\TrackingSession;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;

function unusualMember(Organization $organization, string $name): User
{
    $member = User::factory()->create(['name' => $name]);

    $organization->users()->attach($member, [
        'role_id'    => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER),
        'created_at' => CarbonImmutable::parse('2026-09-01 12:00:00', 'UTC'),
    ]);

    return $member;
}

function unusualLead(): User
{
    $lead = teamLead(['name' => 'Olivia Lead', 'timezone' => 'UTC']);

    $lead->currentOrganization->users()->updateExistingPivot($lead->id, ['created_at' => CarbonImmutable::parse('2026-09-01 12:00:00', 'UTC')]);

    return $lead;
}

function unusualWork(Organization $organization, User $person, string $startedAt, int $seconds, int $idleMinutes): void
{
    $started = CarbonImmutable::parse($startedAt, 'UTC');

    userDashboardEntry($organization, $person, $started, $seconds);

    $organization->run(function () use ($person, $started, $idleMinutes): void {
        $session = TrackingSession::factory()->startedBy($person)->paused()->create();

        for ($minute = 1; $minute <= $idleMinutes; $minute++) {
            Activity::factory()->forSession($session)->idle()->at($started->addMinutes($minute))->create();
        }
    });
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-08 15:00:00', 'UTC'));
});

test('the person with the highest idle share is flagged when it reaches thirty percent', function (): void {
    $lead         = unusualLead();
    $organization = $lead->currentOrganization;
    $idler        = unusualMember($organization, 'Ivo Idle');
    $busy         = unusualMember($organization, 'Bruno Busy');

    unusualWork($organization, $lead, '2026-10-08 08:00', 6000, 0);
    unusualWork($organization, $idler, '2026-10-08 08:00', 6000, 60);
    unusualWork($organization, $busy, '2026-10-08 08:00', 3600, 10);

    leadEveryProject($lead);

    expect(teamDashboardSlot($lead, 'unusualActivity')['alerts'])->toBe([
        ['type' => 'idle', 'userId' => $idler->id, 'name' => 'Ivo Idle', 'idlePercent' => 60, 'idleSeconds' => 3600],
    ]);
});

test('an idle share under thirty percent raises no alert', function (): void {
    $lead         = unusualLead();
    $organization = $lead->currentOrganization;

    unusualWork($organization, $lead, '2026-10-08 08:00', 6000, 29);

    leadEveryProject($lead);

    expect(teamDashboardSlot($lead, 'unusualActivity')['alerts'])->toBe([]);
});

test('a tie on idle share is broken by name', function (): void {
    $lead         = unusualLead();
    $organization = $lead->currentOrganization;
    $bruno        = unusualMember($organization, 'Bruno Idle');
    $ana          = unusualMember($organization, 'Ana Idle');

    unusualWork($organization, $lead, '2026-10-08 08:00', 3600, 0);
    unusualWork($organization, $bruno, '2026-10-08 08:00', 3600, 30);
    unusualWork($organization, $ana, '2026-10-08 08:00', 3600, 30);

    leadEveryProject($lead);

    expect(teamDashboardSlot($lead, 'unusualActivity')['alerts'][0])->toMatchArray(['userId' => $ana->id, 'idlePercent' => 50]);
});

test('absences add up into one alert naming everyone absent, after the idle alert', function (): void {
    $lead         = unusualLead();
    $organization = $lead->currentOrganization;
    $zeca         = unusualMember($organization, 'Zeca Away');
    $amanda       = unusualMember($organization, 'Amanda Away');

    foreach (['2026-10-02', '2026-10-05', '2026-10-06', '2026-10-07'] as $day) {
        unusualWork($organization, $lead, "{$day} 09:00", $day === '2026-10-07' ? 6000 : 3600, $day === '2026-10-07' ? 90 : 0);
    }

    foreach (['2026-10-02', '2026-10-05', '2026-10-06'] as $day) {
        userDashboardEntry($organization, $amanda, CarbonImmutable::parse("{$day} 09:00", 'UTC'), 3600);
    }

    foreach (['2026-10-02', '2026-10-07'] as $day) {
        userDashboardEntry($organization, $zeca, CarbonImmutable::parse("{$day} 09:00", 'UTC'), 3600);
    }

    leadEveryProject($lead);

    expect(teamDashboardSlot($lead, 'unusualActivity', ['period' => '7d'])['alerts'])->toBe([
        ['type' => 'idle', 'userId' => $lead->id, 'name' => 'Olivia Lead', 'idlePercent' => 32, 'idleSeconds' => 5400],
        ['type' => 'absent', 'days' => 3, 'names' => ['Amanda Away', 'Zeca Away']],
    ]);
});

test('with neither condition there are no alerts', function (): void {
    $lead         = unusualLead();
    $organization = $lead->currentOrganization;

    unusualWork($organization, $lead, '2026-10-08 08:00', 3600, 1);

    leadEveryProject($lead);

    expect(teamDashboardSlot($lead, 'unusualActivity')['alerts'])->toBe([]);
});
