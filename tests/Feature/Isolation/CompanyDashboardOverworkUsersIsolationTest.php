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

test('an admin cannot read another organization overwork users', function (): void {
    $ownerA = User::factory()->withOrganization()->create();
    $ownerB = User::factory()->withOrganization()->create();
    $b      = $ownerB->currentOrganization;

    actingAs($ownerA)
        ->getJson(route('dashboard.company.overwork.users', ['organization' => $b->slug, 'signal' => 'over45h', 'period' => 'week']))
        ->assertNotFound();
});

test('overwork users only reflect the current organization, even for a person in both', function (): void {
    $ownerA = User::factory()->withOrganization()->create();
    $ownerB = User::factory()->withOrganization()->create();
    $a      = $ownerA->currentOrganization;
    $b      = $ownerB->currentOrganization;

    $shared = activeMemberOf($a);
    $shared->update(['name' => 'Shared Member']);
    $b->users()->attach($shared, ['role_id' => $b->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $heavyInB = activeMemberOf($b);

    // Shared is heavy only in A; a different person is heavy in B.
    foreach (range(2, 6) as $day) {
        userDashboardEntry($a, $shared, CarbonImmutable::parse("2026-11-0{$day} 08:00", 'UTC'), (int) (9.5 * 3600));
        userDashboardEntry($b, $heavyInB, CarbonImmutable::parse("2026-11-0{$day} 08:00", 'UTC'), (int) (9.5 * 3600));
    }

    actingAs($ownerA)
        ->getJson(route('dashboard.company.overwork.users', ['organization' => $a->slug, 'signal' => 'over45h', 'period' => 'week']))
        ->assertOk()
        ->assertJsonCount(1, 'users')
        ->assertJsonPath('users.0.id', $shared->id);
});
