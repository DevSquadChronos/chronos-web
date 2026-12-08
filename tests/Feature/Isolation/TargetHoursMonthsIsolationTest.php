<?php

declare(strict_types = 1);

use App\Models\MonthlyHourTarget;
use App\Models\User;
use Carbon\CarbonImmutable;

use function Pest\Laravel\actingAs;

test('a member cannot edit another member month target', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-17 12:00:00 UTC'));
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $other        = activeMemberOf($organization);
    $url          = route('targetHours.months.update', ['organization' => $organization->slug, 'month' => '2026-12']);

    actingAs($owner)->post(route('targetHours.months.store', ['organization' => $organization->slug]), ['month' => '2026-12', 'mode' => 'month_total', 'month_total_hours' => 120])->assertSessionHasNoErrors();
    actingAs($other)->put($url, ['mode' => 'month_total', 'month_total_hours' => 90])->assertNotFound();
    expect($organization->run(fn() => MonthlyHourTarget::query()->where('user_id', $owner->id)->firstOrFail()->target_minutes))->toBe(7200);
});

test('a month target is isolated across organizations', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-17 12:00:00 UTC'));
    $user          = User::factory()->withOrganization()->create();
    $otherOwner    = User::factory()->withOrganization()->create();
    $organizationA = $user->currentOrganization;
    $organizationB = $otherOwner->currentOrganization;
    $organizationB->users()->attach($user, ['role_id' => $organizationB->roleIdFor('member')]);

    actingAs($user)->post(route('targetHours.months.store', ['organization' => $organizationA->slug]), ['month' => '2026-12', 'mode' => 'month_total', 'month_total_hours' => 120])->assertSessionHasNoErrors();
    expect($organizationA->run(fn() => MonthlyHourTarget::query()->where('user_id', $user->id)->count()))->toBe(1)
        ->and($organizationB->run(fn() => MonthlyHourTarget::query()->where('user_id', $user->id)->count()))->toBe(0);
});
