<?php

declare(strict_types = 1);

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-20 12:00:00', 'UTC'));
});

function manualTimeUsersUrl(string $slug, array $query = []): string
{
    return route('dashboard.company.manual-time.users', ['organization' => $slug, ...$query]);
}

test('lists the users with manually adjusted time and their amount, excluding tracked-only people', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $editor       = activeMemberOf($organization);
    $editor->update(['name' => 'Manual Editor']);
    $tracker = activeMemberOf($organization);

    userDashboardEntry($organization, $editor, CarbonImmutable::parse('2026-11-18 09:00', 'UTC'), 2 * 3600, ['manually_adjusted_at' => Carbon::parse('2026-11-18 09:05', 'UTC')]);
    userDashboardEntry($organization, $tracker, CarbonImmutable::parse('2026-11-18 09:00', 'UTC'), 3 * 3600);

    $response = actingAs($owner)->getJson(manualTimeUsersUrl($organization->slug, ['period' => 'month']));

    $response->assertOk()
        ->assertJsonCount(1, 'users')
        ->assertJsonPath('users.0.id', $editor->id)
        ->assertJsonPath('users.0.name', 'Manual Editor');

    expect($response->json('users.0.value'))->toContain('manual');
});

test('returns an empty list when no one has manual time', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    userDashboardEntry($organization, $member, CarbonImmutable::parse('2026-11-18 09:00', 'UTC'), 3 * 3600);

    actingAs($owner)
        ->getJson(manualTimeUsersUrl($organization->slug, ['period' => 'month']))
        ->assertOk()
        ->assertJsonCount(0, 'users');
});

test('denies a member without company insights', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    actingAs($member)
        ->getJson(manualTimeUsersUrl($organization->slug, ['period' => 'month']))
        ->assertRedirect();
});

test('breaks equal amount ties by name', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $zoe          = activeMemberOf($organization);
    $zoe->update(['name' => 'Zoe Zephyr']);
    $amy = activeMemberOf($organization);
    $amy->update(['name' => 'Amy Adams']);

    // Both have the same manual amount, so the name decides the order.
    userDashboardEntry($organization, $zoe, CarbonImmutable::parse('2026-11-18 09:00', 'UTC'), 2 * 3600, ['manually_adjusted_at' => Carbon::parse('2026-11-18 09:05', 'UTC')]);
    userDashboardEntry($organization, $amy, CarbonImmutable::parse('2026-11-18 09:00', 'UTC'), 2 * 3600, ['manually_adjusted_at' => Carbon::parse('2026-11-18 09:05', 'UTC')]);

    $response = actingAs($owner)->getJson(manualTimeUsersUrl($organization->slug, ['period' => 'month']));

    $response->assertOk()->assertJsonCount(2, 'users');
    expect($response->json('users.*.name'))->toBe(['Amy Adams', 'Zoe Zephyr']);
});

test('manual time under an hour is shown in minutes', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    userDashboardEntry($organization, activeMemberOf($organization), CarbonImmutable::parse('2026-11-18 09:00', 'UTC'), 45 * 60, ['manually_adjusted_at' => Carbon::parse('2026-11-18 09:05', 'UTC')]);

    actingAs($owner)
        ->getJson(manualTimeUsersUrl($organization->slug, ['period' => 'month']))
        ->assertJsonPath('users.0.value', '45m manual');
});
