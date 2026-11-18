<?php

declare(strict_types = 1);

use App\Models\MonthlyHourTarget;
use App\Models\User;
use Carbon\CarbonImmutable;

use function Pest\Laravel\actingAs;

test('use default immediately hides a month and undo restores its value and note', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-17 12:00:00 UTC'));
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    $args         = ['organization' => $organization->slug];

    actingAs($user)->post(route('targetHours.months.store', $args), ['month' => '2026-12', 'mode' => 'month_total', 'month_total_hours' => 120, 'note' => 'Holidays'])->assertSessionHasNoErrors();
    actingAs($user)->delete(route('targetHours.months.destroy', $args + ['month' => '2026-12']))->assertSessionHasNoErrors();

    expect($organization->run(fn() => MonthlyHourTarget::query()->where('user_id', $user->id)->count()))->toBe(0);

    actingAs($user)->post(route('targetHours.months.restore', $args + ['month' => '2026-12']))->assertSessionHasNoErrors();

    $target = $organization->run(fn() => MonthlyHourTarget::query()->where('user_id', $user->id)->firstOrFail());
    expect($target->mode->value)->toBe('month_total')
        ->and($target->target_minutes)->toBe(7200)
        ->and($target->note)->toBe('Holidays');
});

test('reset undo still works when the click reaches the server after the five-second toast', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-17 12:00:00 UTC'));
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    $args         = ['organization' => $organization->slug];

    actingAs($user)->post(route('targetHours.months.store', $args), ['month' => '2026-12', 'mode' => 'per_workday', 'per_workday_minutes' => 360])->assertSessionHasNoErrors();
    actingAs($user)->delete(route('targetHours.months.destroy', $args + ['month' => '2026-12']))->assertSessionHasNoErrors();
    $this->travel(7)->seconds();

    actingAs($user)->post(route('targetHours.months.restore', $args + ['month' => '2026-12']))->assertSessionHasNoErrors();
    expect($organization->run(fn() => MonthlyHourTarget::query()->where('user_id', $user->id)->count()))->toBe(1);
});

test('reset undo expires after ten seconds', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-17 12:00:00 UTC'));
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    $args         = ['organization' => $organization->slug];

    actingAs($user)->post(route('targetHours.months.store', $args), ['month' => '2026-12', 'mode' => 'per_workday', 'per_workday_minutes' => 360])->assertSessionHasNoErrors();
    actingAs($user)->delete(route('targetHours.months.destroy', $args + ['month' => '2026-12']))->assertSessionHasNoErrors();
    $this->travel(11)->seconds();

    actingAs($user)->post(route('targetHours.months.restore', $args + ['month' => '2026-12']))->assertSessionHasErrors('month');
    expect($organization->run(fn() => MonthlyHourTarget::query()->where('user_id', $user->id)->count()))->toBe(0);
});

test('undo can restore a month that became past during its five-second window', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-31 23:59:57 UTC'));
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    $args         = ['organization' => $organization->slug, 'month' => '2026-12'];

    actingAs($user)->post(route('targetHours.months.store', ['organization' => $organization->slug]), ['month' => '2026-12', 'mode' => 'month_total', 'month_total_hours' => 120])->assertSessionHasNoErrors();
    actingAs($user)->delete(route('targetHours.months.destroy', $args))->assertSessionHasNoErrors();
    $this->travel(4)->seconds();

    actingAs($user)->post(route('targetHours.months.restore', $args))->assertSessionHasNoErrors();
    expect($organization->run(fn() => MonthlyHourTarget::query()->where('user_id', $user->id)->count()))->toBe(1);
});
