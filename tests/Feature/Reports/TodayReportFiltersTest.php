<?php

declare(strict_types = 1);

use App\Actions\Reports\BuildTodayReport;
use App\DTO\Reports\TodayQueryDTO;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Tests\Support\TodayReport;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-04T15:00:00Z'));
});

/**
 * @param  array<int, array<string, mixed>>  $rows
 * @return array<int, int>
 */
function todayIds(array $rows): array
{
    return collect($rows)->pluck('userId')->map(fn($id) => (int) $id)->all();
}

test('the report period never changes the day shown', function (array $period): void {
    $owner  = User::factory()->withOrganization()->create();
    $org    = $owner->currentOrganization;
    $member = TodayReport::member($org, 'Ana');

    editTimeEntryFor($org, $member, editTimeProjectFor($org, $member), '2026-11-04T09:00:00Z', '2026-11-04T10:00:00Z');

    expect(TodayReport::rowOf(TodayReport::rows($owner, $period), $member))->toMatchArray(['date' => '2026-11-04', 'workedSeconds' => 3600]);
})->with([
    'last week' => [['period' => 'last-week']],
    'a range'   => [['period' => 'range', 'start' => '2026-10-01', 'end' => '2026-10-10']],
]);

test('the person filter shows only that person', function (): void {
    $owner = User::factory()->withOrganization()->create();
    $ana   = TodayReport::member($owner->currentOrganization, 'Ana');
    TodayReport::member($owner->currentOrganization, 'Bruno');

    expect(todayIds(TodayReport::rows($owner, ['person' => [$ana->id]])))->toBe([$ana->id]);
});

test('the project filter lists only that project members, and counts only that project', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $org    = $owner->currentOrganization;
    $ana    = TodayReport::member($org, 'Ana');
    $bruno  = TodayReport::member($org, 'Bruno');
    $first  = editTimeProjectFor($org, $ana, 'First');
    $second = editTimeProjectFor($org, $ana, 'Second');

    attachToProject($org, $second, $bruno);

    editTimeEntryFor($org, $ana, $first, '2026-11-04T09:00:00Z', '2026-11-04T10:00:00Z');
    editTimeEntryFor($org, $ana, $second, '2026-11-04T11:00:00Z', '2026-11-04T13:00:00Z');
    editTimeEntryFor($org, $bruno, $second, '2026-11-04T09:00:00Z', '2026-11-04T10:00:00Z');

    $rows = TodayReport::rows($owner, ['project' => [$first->id]]);

    expect(todayIds($rows))->toBe([$ana->id])
        ->and(TodayReport::rowOf($rows, $ana)['workedSeconds'])->toBe(3600);
});

test('a project with no members lists no one', function (): void {
    $owner   = User::factory()->withOrganization()->create();
    $org     = $owner->currentOrganization;
    $ana     = TodayReport::member($org, 'Ana');
    $project = $org->run(fn() => App\Models\Project::factory()->create(['name' => 'Empty']));

    expect(todayIds(TodayReport::rows($owner, ['project' => [$project->id]])))->toBeEmpty();
});

test('the team filter shows only people holding that role', function (): void {
    $owner = User::factory()->withOrganization()->create();
    $org   = $owner->currentOrganization;
    $admin = TodayReport::member($org, 'Ana', role: DefaultOrganizationRoles::ADMIN);
    $dev   = TodayReport::member($org, 'Bruno');

    expect(todayIds(TodayReport::rows($owner, ['team' => [DefaultOrganizationRoles::MEMBER]])))->toBe([$dev->id])
        ->and(todayIds(TodayReport::rows($owner, ['team' => [DefaultOrganizationRoles::ADMIN]])))->toBe([$admin->id]);
});

test('a person or project from another organization is dropped instead of filtering', function (): void {
    $owner      = User::factory()->withOrganization()->create();
    $ana        = TodayReport::member($owner->currentOrganization, 'Ana');
    $otherOwner = User::factory()->withOrganization()->create();
    $stranger   = TodayReport::member($otherOwner->currentOrganization, 'Eve');
    $foreign    = editTimeProjectFor($otherOwner->currentOrganization, $stranger);

    $rows = TodayReport::rows($owner, ['person' => [$stranger->id], 'project' => [$foreign->id]]);

    expect(todayIds($rows))->toContain($owner->id, $ana->id)->not->toContain($stranger->id);
});

test('the report only lists the people the viewer is allowed to see', function (): void {
    $owner   = User::factory()->withOrganization()->create();
    $org     = $owner->currentOrganization;
    $allowed = TodayReport::member($org, 'Ana');
    TodayReport::member($org, 'Bruno');

    $rows = $org->run(fn() => app(BuildTodayReport::class)->handle(
        $org,
        new TodayQueryDTO(visibleUserIds: [$allowed->id]),
        CarbonImmutable::now(),
    ));

    expect(collect($rows)->pluck('userId')->all())->toBe([$allowed->id]);
});

test('a manager sees only themselves and the people who share a project with them', function (): void {
    $owner   = User::factory()->withOrganization()->create();
    $org     = $owner->currentOrganization;
    $manager = TodayReport::member($org, 'Mia', role: DefaultOrganizationRoles::MANAGER);
    $peer    = TodayReport::member($org, 'Ana');
    $other   = TodayReport::member($org, 'Bruno');
    $project = editTimeProjectFor($org, $manager, 'Shared');

    attachToProject($org, $project, $peer);
    editTimeEntryFor($org, $peer, $project, '2026-11-04T09:00:00Z', '2026-11-04T10:00:00Z');

    $rows = TodayReport::rows($manager, organization: $org);

    expect(todayIds($rows))->toContain($manager->id, $peer->id)->not->toContain($other->id, $owner->id)
        ->and(TodayReport::rowOf($rows, $peer)['workedSeconds'])->toBe(3600);
});

test('a manager does not see a colleague time on projects outside theirs', function (): void {
    $owner   = User::factory()->withOrganization()->create();
    $org     = $owner->currentOrganization;
    $manager = TodayReport::member($org, 'Mia', role: DefaultOrganizationRoles::MANAGER);
    $peer    = TodayReport::member($org, 'Ana');
    $shared  = editTimeProjectFor($org, $manager, 'Shared');
    $private = editTimeProjectFor($org, $peer, 'Private');

    attachToProject($org, $shared, $peer);
    editTimeEntryFor($org, $peer, $private, '2026-11-04T09:00:00Z', '2026-11-04T11:00:00Z');

    expect(TodayReport::rowOf(TodayReport::rows($manager, organization: $org), $peer))
        ->toMatchArray(['workedSeconds' => 0, 'status' => 'not_started', 'bands' => []]);
});

test('a manager still sees the PTO of the people they can see', function (): void {
    $owner   = User::factory()->withOrganization()->create();
    $org     = $owner->currentOrganization;
    $manager = TodayReport::member($org, 'Mia', role: DefaultOrganizationRoles::MANAGER);
    $peer    = TodayReport::member($org, 'Ana');
    $project = editTimeProjectFor($org, $manager, 'Shared');

    attachToProject($org, $project, $peer);
    $org->run(fn() => TimeEntry::factory()->pto()->forUser($peer->id)->create([
        'started_at' => '2026-11-04 00:00:00',
        'ended_at'   => '2026-11-04 08:00:00',
    ]));

    expect(TodayReport::rowOf(TodayReport::rows($manager, organization: $org), $peer))
        ->toMatchArray(['status' => 'time_off', 'workedSeconds' => 28800]);
});

test('a project filter does not count a PTO, since it belongs to no project', function (): void {
    $owner   = User::factory()->withOrganization()->create();
    $org     = $owner->currentOrganization;
    $ana     = TodayReport::member($org, 'Ana');
    $project = editTimeProjectFor($org, $ana, 'Only');

    $org->run(fn() => TimeEntry::factory()->pto()->forUser($ana->id)->create([
        'started_at' => '2026-11-04 00:00:00',
        'ended_at'   => '2026-11-04 08:00:00',
    ]));

    $rows = TodayReport::rows($owner, ['project' => [$project->id]]);

    expect(todayIds($rows))->toBe([$ana->id])
        ->and(TodayReport::rowOf($rows, $ana))->toMatchArray(['status' => 'not_started', 'workedSeconds' => 0, 'bands' => []]);
});

test('a manager filtering by project counts only that project', function (): void {
    $org     = User::factory()->withOrganization()->create()->currentOrganization;
    $manager = activeMemberOf($org, DefaultOrganizationRoles::MANAGER);
    $ana     = TodayReport::member($org, 'Ana');
    $first   = editTimeProjectFor($org, $ana, 'First');
    $second  = editTimeProjectFor($org, $ana, 'Second');

    attachToProject($org, $first, $manager);
    attachToProject($org, $second, $manager);
    editTimeEntryFor($org, $ana, $first, '2026-11-04T09:00:00Z', '2026-11-04T10:00:00Z');
    editTimeEntryFor($org, $ana, $second, '2026-11-04T11:00:00Z', '2026-11-04T13:00:00Z');

    $rows = TodayReport::rows($manager, ['project' => [$first->id]], $org);

    expect(TodayReport::rowOf($rows, $ana)['workedSeconds'])->toBe(3600);
});
