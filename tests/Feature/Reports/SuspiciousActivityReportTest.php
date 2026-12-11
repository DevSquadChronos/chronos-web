<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\SuspiciousActivityEvent;
use App\Models\SuspiciousActivityOccurrence;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;

use function Pest\Laravel\actingAs;

/**
 * @param array<string, mixed> $query
 * @return array<string, mixed>
 */
function suspiciousActivityReport(User $viewer, array $query = []): array
{
    return reportsSlot($viewer, 'suspiciousActivity', ['tab' => 'suspicious-activity', ...$query]);
}

/**
 * Suspicious activity events for a person, by default on a day inside last week (the default report period).
 */
function suspiciousEvents(Organization $organization, User $user, string $state, int $count = 1, string $startedAt = '2026-10-21 09:00:00'): void
{
    $organization->run(fn() => SuspiciousActivityEvent::factory()
        ->count($count)
        ->by($user)
        ->{$state}()
        ->at(CarbonImmutable::parse($startedAt, 'UTC'))
        ->create());
}

/**
 * @param array<string, mixed> $report
 * @return array<string, int>
 */
function suspiciousPatternCounts(array $report): array
{
    return collect($report['patterns'])->pluck('count', 'pattern')->all();
}

test('the tab is offered and its report is deferred on the suspicious activity tab only', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $page = fn(string $tab) => actingAs($owner)->get(reportsUrl($organization, ['tab' => $tab]))->assertOk()->viewData('page');

    expect(array_column($page('overview')['props']['tabs'], 'label', 'value'))->toHaveKey('suspicious-activity', 'Suspicious activity')
        ->and($page('suspicious-activity')['deferredProps']['suspicious-activity'] ?? [])->toContain('suspiciousActivity')
        ->and($page('overview')['props'])->not->toHaveKey('suspiciousActivity')
        ->and($page('overview')['deferredProps'] ?? [])->not->toHaveKey('suspicious-activity');
});

test('events are totalled and broken down by every pattern, zeros included', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');

    suspiciousEvents($organization, $alice, 'externalDevice', 2);
    suspiciousEvents($organization, $alice, 'gitRemoteChanged');

    $report = suspiciousActivityReport($owner);

    expect($report['totalEvents'])->toBe(3)
        ->and(suspiciousPatternCounts($report))->toBe([
            'external_device'     => 2,
            'suspicious_command'  => 0,
            'artificial_activity' => 0,
            'git_remote_changed'  => 1,
        ])
        ->and($report['patterns'][0])->toBe([
            'pattern'     => 'external_device',
            'label'       => 'External device connected',
            'description' => 'An external storage device, such as a USB drive, was connected.',
            'count'       => 2,
        ]);
});

test('events per user divides the events by the people in scope', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $members = collect(['Alice', 'Bruno', 'Carla', 'Diego', 'Elisa'])->map(fn(string $name) => reportsMember($organization, $name));

    $members->each(fn(User $member) => suspiciousEvents($organization, $member, 'externalDevice', 2));
    suspiciousEvents($organization, $owner, 'suspiciousCommand', 2);

    $report = suspiciousActivityReport($owner);

    expect($report['totalEvents'])->toBe(12)
        ->and($report['usersInScope'])->toBe(6)
        ->and($report['eventsPerUser'])->toEqual(2.0);
});

test('events per user is rounded to one decimal', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    reportsMember($organization, 'Alice Dev');
    reportsMember($organization, 'Bruno Dev');

    suspiciousEvents($organization, $owner, 'externalDevice');

    expect(suspiciousActivityReport($owner)['eventsPerUser'])->toEqual(0.3);
});

test('only events that started inside the period are counted', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');

    suspiciousEvents($organization, $alice, 'externalDevice', startedAt: '2026-10-19 00:00:00');
    suspiciousEvents($organization, $alice, 'externalDevice', startedAt: '2026-10-25 23:59:59');
    suspiciousEvents($organization, $alice, 'externalDevice', startedAt: '2026-10-18 23:59:59');
    suspiciousEvents($organization, $alice, 'externalDevice', startedAt: '2026-10-26 00:00:00');

    expect(suspiciousActivityReport($owner)['totalEvents'])->toBe(2);
});

test('every day of the period is listed with its events per pattern in the viewer timezone', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $owner->update(['timezone' => 'America/Sao_Paulo']);
    $alice = reportsMember($organization, 'Alice Dev');

    suspiciousEvents($organization, $alice, 'artificialActivity', startedAt: '2026-10-22 01:00:00');
    suspiciousEvents($organization, $alice, 'externalDevice', startedAt: '2026-10-22 15:00:00');

    $days = collect(suspiciousActivityReport($owner)['days'])->keyBy('date');

    expect($days->keys()->all())->toBe(['2026-10-19', '2026-10-20', '2026-10-21', '2026-10-22', '2026-10-23', '2026-10-24', '2026-10-25'])
        ->and($days['2026-10-21']['counts'])->toBe(['external_device' => 0, 'suspicious_command' => 0, 'artificial_activity' => 1, 'git_remote_changed' => 0])
        ->and($days['2026-10-22']['counts'])->toBe(['external_device' => 1, 'suspicious_command' => 0, 'artificial_activity' => 0, 'git_remote_changed' => 0])
        ->and($days['2026-10-23']['counts'])->toBe(['external_device' => 0, 'suspicious_command' => 0, 'artificial_activity' => 0, 'git_remote_changed' => 0]);
});

test('people with events are listed by total, then name, with their counts per pattern', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');
    $bruno = reportsMember($organization, 'Bruno Dev');
    $carla = reportsMember($organization, 'Carla Dev');
    reportsMember($organization, 'Quiet Quinn');

    suspiciousEvents($organization, $alice, 'externalDevice');
    suspiciousEvents($organization, $bruno, 'externalDevice');
    suspiciousEvents($organization, $carla, 'suspiciousCommand', 2);
    suspiciousEvents($organization, $carla, 'gitRemoteChanged');

    $people = suspiciousActivityReport($owner)['people'];

    expect(array_column($people, 'name'))->toBe(['Carla Dev', 'Alice Dev', 'Bruno Dev'])
        ->and($people[0])->toBe([
            'userId' => $carla->id,
            'name'   => 'Carla Dev',
            'total'  => 3,
            'counts' => ['external_device' => 0, 'suspicious_command' => 2, 'artificial_activity' => 0, 'git_remote_changed' => 1],
        ]);
});

test('the total matches the sum of patterns, people and days', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');
    $bruno = reportsMember($organization, 'Bruno Dev');

    suspiciousEvents($organization, $alice, 'externalDevice', 3, '2026-10-20 10:00:00');
    suspiciousEvents($organization, $bruno, 'artificialActivity', 2, '2026-10-24 22:00:00');
    suspiciousEvents($organization, $bruno, 'suspiciousCommand', 1, '2026-10-19 08:00:00');

    $report = suspiciousActivityReport($owner);

    expect($report['totalEvents'])->toBe(6)
        ->and(array_sum(suspiciousPatternCounts($report)))->toBe(6)
        ->and(array_sum(array_column($report['people'], 'total')))->toBe(6)
        ->and(collect($report['days'])->sum(fn(array $day) => array_sum($day['counts'])))->toBe(6);
});

test('the team filter narrows the events and the people in scope', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');
    $bruno = reportsMember($organization, 'Bruno Dev');

    suspiciousEvents($organization, $alice, 'externalDevice');
    suspiciousEvents($organization, $bruno, 'externalDevice');
    suspiciousEvents($organization, $owner, 'externalDevice', 4);

    $report = suspiciousActivityReport($owner, ['team' => [DefaultOrganizationRoles::MEMBER]]);

    expect($report['totalEvents'])->toBe(2)
        ->and($report['usersInScope'])->toBe(2)
        ->and(array_column($report['people'], 'name'))->toBe(['Alice Dev', 'Bruno Dev']);
});

test('the person filter narrows the events to that person', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');
    $bruno = reportsMember($organization, 'Bruno Dev');

    suspiciousEvents($organization, $alice, 'externalDevice', 2);
    suspiciousEvents($organization, $bruno, 'externalDevice');

    $report = suspiciousActivityReport($owner, ['person' => [$alice->id]]);

    expect($report['totalEvents'])->toBe(2)
        ->and($report['usersInScope'])->toBe(1)
        ->and($report['eventsPerUser'])->toEqual(2.0);
});

test('a period without events reports zeros and no people', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    reportsMember($organization, 'Alice Dev');

    $report = suspiciousActivityReport($owner);

    expect($report['totalEvents'])->toBe(0)
        ->and($report['people'])->toBe([])
        ->and(array_values(suspiciousPatternCounts($report)))->toBe([0, 0, 0, 0])
        ->and($report['eventsPerUser'])->toEqual(0.0);
});

test('reported details never reach the page', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');

    $organization->run(fn() => SuspiciousActivityOccurrence::factory()
        ->for(SuspiciousActivityEvent::factory()->by($alice)->suspiciousCommand()->at(CarbonImmutable::parse('2026-10-21 09:00:00', 'UTC')), 'event')
        ->create(['details' => ['command' => 'export TOKEN=s3cr3t']]));

    $report = suspiciousActivityReport($owner);

    expect($report['totalEvents'])->toBe(1)
        ->and(json_encode($report))->not->toContain('s3cr3t');
});

test('a product manager counts only the people they manage while the owner counts everyone', function (): void {
    ['manager' => $manager, 'organization' => $organization] = reportsManagerOrganization();
    overrideOrganizationPermission($organization, $manager, OrganizationPermission::ViewSecurityEvents, true);

    $owner = $organization->users()->where('name', 'Olivia Owner')->firstOrFail();
    $alice = $organization->users()->where('name', 'Alice Peer')->firstOrFail();
    $bob   = $organization->users()->where('name', 'Bob Stranger')->firstOrFail();

    suspiciousEvents($organization, $alice, 'externalDevice', 2);
    suspiciousEvents($organization, $manager, 'gitRemoteChanged');
    suspiciousEvents($organization, $bob, 'suspiciousCommand', 5);

    $managerReport = suspiciousActivityReport($manager);
    $ownerReport   = suspiciousActivityReport($owner);

    expect($managerReport['totalEvents'])->toBe(3)
        ->and($managerReport['usersInScope'])->toBe(2)
        ->and(array_column($managerReport['people'], 'name'))->toBe(['Alice Peer', 'Pat Manager'])
        ->and(suspiciousPatternCounts($managerReport)['suspicious_command'])->toBe(0)
        ->and($ownerReport['totalEvents'])->toBe(8)
        ->and($ownerReport['usersInScope'])->toBe(4)
        ->and(array_column($ownerReport['people'], 'name'))->toBe(['Bob Stranger', 'Alice Peer', 'Pat Manager']);
});

test('a product manager cannot reach an unmanaged person through the person filter', function (): void {
    ['manager' => $manager, 'organization' => $organization] = reportsManagerOrganization();
    overrideOrganizationPermission($organization, $manager, OrganizationPermission::ViewSecurityEvents, true);

    $alice = $organization->users()->where('name', 'Alice Peer')->firstOrFail();
    $bob   = $organization->users()->where('name', 'Bob Stranger')->firstOrFail();

    suspiciousEvents($organization, $alice, 'externalDevice');
    suspiciousEvents($organization, $bob, 'suspiciousCommand', 5);

    $report = suspiciousActivityReport($manager, ['person' => [$bob->id]]);

    expect(array_column($report['people'], 'name'))->not->toContain('Bob Stranger')
        ->and(suspiciousPatternCounts($report)['suspicious_command'])->toBe(0);
});
