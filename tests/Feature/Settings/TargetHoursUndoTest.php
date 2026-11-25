<?php

declare(strict_types = 1);

use App\Models\MonthlyHourTarget;
use App\Models\User;
use Carbon\CarbonImmutable;

use function Pest\Laravel\actingAs;

test('a new target after reset cannot be replaced by the old undo', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-17 12:00:00 UTC'));
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    $args         = ['organization' => $organization->slug];
    $monthArgs    = $args + ['month' => '2026-12'];

    actingAs($user)->post(route('targetHours.months.store', $args), ['month' => '2026-12', 'mode' => 'month_total', 'month_total_hours' => 120])->assertSessionHasNoErrors();
    actingAs($user)->delete(route('targetHours.months.destroy', $monthArgs))->assertSessionHasNoErrors();
    actingAs($user)->post(route('targetHours.months.store', $args), ['month' => '2026-12', 'mode' => 'month_total', 'month_total_hours' => 90])->assertSessionHasNoErrors();
    actingAs($user)->post(route('targetHours.months.restore', $monthArgs))->assertSessionHasErrors('month');

    expect($organization->run(fn() => MonthlyHourTarget::query()->where('user_id', $user->id)->firstOrFail()->target_minutes))->toBe(5400);
});

test('a reset can only be restored once', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-17 12:00:00 UTC'));
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    $args         = ['organization' => $organization->slug];
    $monthArgs    = $args + ['month' => '2026-12'];

    actingAs($user)->post(route('targetHours.months.store', $args), ['month' => '2026-12', 'mode' => 'month_total', 'month_total_hours' => 120])->assertSessionHasNoErrors();
    actingAs($user)->delete(route('targetHours.months.destroy', $monthArgs))->assertSessionHasNoErrors();
    actingAs($user)->post(route('targetHours.months.restore', $monthArgs))->assertSessionHasNoErrors();
    actingAs($user)->post(route('targetHours.months.restore', $monthArgs))->assertSessionHasErrors('month');
});
