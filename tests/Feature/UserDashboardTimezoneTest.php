<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-08 12:00:00', 'UTC'));
});

test('an entry crossing midnight UTC counts on the local day it starts', function (): void {
    $user         = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create(['timezone' => 'America/Sao_Paulo']);
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, CarbonImmutable::parse('2026-10-08 01:30:00', 'UTC'), 3600);

    expect(userDashboardSlot($user, 'summary', ['period' => 'yesterday'])['trackedSeconds'])->toBe(3600)
        ->and(userDashboardSlot($user, 'summary', ['period' => 'today'])['trackedSeconds'])->toBe(0);
});

test('changing the stored timezone shifts the window and the totals', function (): void {
    $user         = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create(['timezone' => 'America/Sao_Paulo']);
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, CarbonImmutable::parse('2026-10-08 01:30:00', 'UTC'), 3600);

    actingAs($user)
        ->from(userDashboardUrl($organization))
        ->put(route('time.timezone.update', ['organization' => $organization->slug]), ['timezone' => 'Asia/Tokyo'])
        ->assertRedirect(userDashboardUrl($organization));

    $user->refresh();

    actingAs($user)
        ->get(userDashboardUrl($organization, ['period' => 'yesterday']))
        ->assertInertia(fn(Assert $page) => $page
            ->where('timezone', 'Asia/Tokyo')
            ->where('window.startDate', '2026-10-07'));

    expect(userDashboardSlot($user, 'summary', ['period' => 'today'])['trackedSeconds'])->toBe(3600)
        ->and(userDashboardSlot($user, 'summary', ['period' => 'yesterday'])['trackedSeconds'])->toBe(0);
});

test('the selected period applies to every section', function (string $period, int $expectedSeconds): void {
    $user         = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create(['timezone' => 'America/Sao_Paulo']);
    $organization = $user->currentOrganization;
    $project      = $organization->run(fn() => Project::factory()->create(['name' => 'Chronos']));

    $local = fn(string $dateTime) => CarbonImmutable::parse($dateTime, 'America/Sao_Paulo');

    userDashboardEntry($organization, $user, $local('2026-10-08 08:00'), 100, ['project_id' => $project->id]);
    userDashboardEntry($organization, $user, $local('2026-10-07 08:00'), 200, ['project_id' => $project->id]);
    userDashboardEntry($organization, $user, $local('2026-10-02 08:00'), 400, ['project_id' => $project->id]);
    userDashboardEntry($organization, $user, $local('2026-10-01 23:59'), 800, ['project_id' => $project->id]);

    expect(userDashboardSlot($user, 'summary', ['period' => $period])['trackedSeconds'])->toBe($expectedSeconds)
        ->and(userDashboardSlot($user, 'topProjects', ['period' => $period])['totalSeconds'])->toBe($expectedSeconds);
})->with([
    'yesterday' => ['yesterday', 200],
    '7d'        => ['7d', 100 + 200 + 400],
]);

test('a user without a stored timezone uses UTC', function (): void {
    $user = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create(['timezone' => null]);

    actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page
            ->where('timezone', 'UTC')
            ->where('hasStoredTimezone', false)
            ->where('window.startDate', '2026-10-08'));
});
