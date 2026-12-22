<?php

declare(strict_types = 1);

use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-06 23:59:00', 'UTC'));
});

function overworkUsersUrl(string $slug, string $signal, array $query = []): string
{
    return route('dashboard.company.overwork.users', ['organization' => $slug, 'signal' => $signal, ...$query]);
}

test('lists the users behind the over-45h signal with a value, excluding people under the limit', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $heavy        = activeMemberOf($organization);
    $heavy->update(['name' => 'Heavy Worker']);
    $normal = activeMemberOf($organization);

    foreach (range(2, 6) as $day) {
        userDashboardEntry($organization, $heavy, CarbonImmutable::parse("2026-11-0{$day} 08:00", 'UTC'), (int) (9.5 * 3600));
        userDashboardEntry($organization, $normal, CarbonImmutable::parse("2026-11-0{$day} 08:00", 'UTC'), 8 * 3600);
    }

    $response = actingAs($owner)->getJson(overworkUsersUrl($organization->slug, 'over45h', ['period' => 'week']));

    $response->assertOk()
        ->assertJsonPath('signal', 'over45h')
        ->assertJsonCount(1, 'users')
        ->assertJsonPath('users.0.id', $heavy->id)
        ->assertJsonPath('users.0.name', 'Heavy Worker');

    expect($response->json('users.0.value'))->toContain('in a week');
});

test('respects the role filter', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    foreach (range(2, 6) as $day) {
        userDashboardEntry($organization, $manager, CarbonImmutable::parse("2026-11-0{$day} 08:00", 'UTC'), (int) (9.5 * 3600));
        userDashboardEntry($organization, $member, CarbonImmutable::parse("2026-11-0{$day} 08:00", 'UTC'), (int) (9.5 * 3600));
    }

    actingAs($owner)
        ->getJson(overworkUsersUrl($organization->slug, 'over45h', ['period' => 'week', 'role' => DefaultOrganizationRoles::MANAGER]))
        ->assertOk()
        ->assertJsonCount(1, 'users')
        ->assertJsonPath('users.0.id', $manager->id);
});

test('returns an empty list when no one matches the signal', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    userDashboardEntry($organization, $member, CarbonImmutable::parse('2026-11-04 10:00', 'UTC'), 3600);

    actingAs($owner)
        ->getJson(overworkUsersUrl($organization->slug, 'weekends', ['period' => 'week']))
        ->assertOk()
        ->assertJsonPath('signal', 'weekends')
        ->assertJsonCount(0, 'users');
});

test('rejects an unknown signal with 404', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->getJson(overworkUsersUrl($organization->slug, 'bogus'))
        ->assertNotFound();
});

test('denies a member without company insights', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    actingAs($member)
        ->getJson(overworkUsersUrl($organization->slug, 'over45h', ['period' => 'week']))
        ->assertRedirect();
});

test('breaks equal severity ties by name', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $zoe          = activeMemberOf($organization);
    $zoe->update(['name' => 'Zoe Zephyr']);
    $amy = activeMemberOf($organization);
    $amy->update(['name' => 'Amy Adams']);

    // Both touch exactly one weekend day (Sunday 2026-11-01), so they share the same severity.
    userDashboardEntry($organization, $zoe, CarbonImmutable::parse('2026-11-01 10:00', 'UTC'), 3600);
    userDashboardEntry($organization, $amy, CarbonImmutable::parse('2026-11-01 10:00', 'UTC'), 3600);

    $response = actingAs($owner)->getJson(overworkUsersUrl($organization->slug, 'weekends', ['period' => 'month']));

    $response->assertOk()->assertJsonCount(2, 'users');
    expect($response->json('users.*.name'))->toBe(['Amy Adams', 'Zoe Zephyr']);
});

test('lists the people behind the late nights signal with how many nights they worked', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $nightOwl     = activeMemberOf($organization);
    $twoNights    = activeMemberOf($organization);

    foreach (['02', '03', '04'] as $day) {
        userDashboardEntry($organization, $nightOwl, CarbonImmutable::parse("2026-11-{$day} 21:30", 'UTC'), 3600);
    }

    foreach (['02', '03'] as $day) {
        userDashboardEntry($organization, $twoNights, CarbonImmutable::parse("2026-11-{$day} 21:30", 'UTC'), 3600);
    }

    actingAs($owner)
        ->getJson(overworkUsersUrl($organization->slug, 'lateNights', ['period' => 'week']))
        ->assertOk()
        ->assertJsonCount(1, 'users')
        ->assertJsonPath('users.0.id', $nightOwl->id)
        ->assertJsonPath('users.0.value', '3 late nights in a week');
});
