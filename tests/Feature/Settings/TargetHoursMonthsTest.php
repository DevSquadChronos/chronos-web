<?php

declare(strict_types = 1);

use App\Models\MonthlyHourTarget;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('a month total and a per-workday target keep one selected value and show both figures', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-17 12:00:00 UTC'));
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    $url          = route('targetHours.months.store', ['organization' => $organization->slug]);

    actingAs($user)->post($url, ['month' => '2026-12', 'mode' => 'month_total', 'month_total_hours' => 120, 'note' => 'Holidays from 21 Dec'])->assertSessionHasNoErrors();
    actingAs($user)->post($url, ['month' => '2027-01', 'mode' => 'per_workday', 'per_workday_minutes' => 360])->assertSessionHasNoErrors();

    actingAs($user)->get(route('targetHours.edit', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('availableMonths.1.month', '2026-12')
            ->where('availableMonths.1.workdays', 23)
            ->where('availableMonths.2.workdays', 21)
            ->missing('targets')
            ->loadDeferredProps(fn(Assert $loaded) => $loaded
                ->has('targets', 2)
                ->where('targets.0.month', '2026-12')
                ->where('targets.0.monthTotalMinutes', 7200)
                ->where('targets.0.dailyDisplayMinutes', 313)
                ->where('targets.0.note', 'Holidays from 21 Dec')
                ->where('targets.1.monthTotalMinutes', 7560)));

    expect($organization->run(fn() => MonthlyHourTarget::query()->where('user_id', $user->id)->count()))->toBe(2);
});

test('editing a target changes mode and value but not its month', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-17 12:00:00 UTC'));
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    $args         = ['organization' => $organization->slug];

    actingAs($user)->post(route('targetHours.months.store', $args), ['month' => '2026-12', 'mode' => 'month_total', 'month_total_hours' => 120])->assertSessionHasNoErrors();
    actingAs($user)->put(route('targetHours.months.update', $args + ['month' => '2026-12']), ['mode' => 'per_workday', 'per_workday_minutes' => 360, 'note' => 'Launch'])->assertSessionHasNoErrors();

    $target = $organization->run(fn() => MonthlyHourTarget::query()->where('user_id', $user->id)->firstOrFail());
    expect($target->month->format('Y-m'))->toBe('2026-12')
        ->and($target->mode->value)->toBe('per_workday')
        ->and($target->target_minutes)->toBe(360)
        ->and($target->note)->toBe('Launch');
});

test('invalid month targets do not change saved targets', function (array $payload, string $field): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-17 12:00:00 UTC'));
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    $url          = route('targetHours.months.store', ['organization' => $organization->slug]);

    actingAs($user)->post($url, $payload)->assertSessionHasErrors($field);
    expect($organization->run(fn() => MonthlyHourTarget::query()->count()))->toBe(0);
})->with([
    'missing month'    => [['mode' => 'month_total', 'month_total_hours' => 120], 'month'],
    'past month'       => [['month' => '2026-10', 'mode' => 'month_total', 'month_total_hours' => 120], 'month'],
    'beyond window'    => [['month' => '2027-11', 'mode' => 'month_total', 'month_total_hours' => 120], 'month'],
    'zero total'       => [['month' => '2026-12', 'mode' => 'month_total', 'month_total_hours' => 0], 'month_total_hours'],
    'fractional total' => [['month' => '2026-12', 'mode' => 'month_total', 'month_total_hours' => 120.5], 'month_total_hours'],
    'over capacity'    => [['month' => '2026-12', 'mode' => 'month_total', 'month_total_hours' => 553], 'month_total_hours'],
    'bad step'         => [['month' => '2026-12', 'mode' => 'per_workday', 'per_workday_minutes' => 365], 'per_workday_minutes'],
    'long note'        => [['month' => '2026-12', 'mode' => 'month_total', 'month_total_hours' => 120, 'note' => str_repeat('x', 81)], 'note'],
]);

test('a second active target for the same month is refused', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-17 12:00:00 UTC'));
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    $url          = route('targetHours.months.store', ['organization' => $organization->slug]);
    $payload      = ['month' => '2026-12', 'mode' => 'month_total', 'month_total_hours' => 120];

    actingAs($user)->post($url, $payload)->assertSessionHasNoErrors();
    actingAs($user)->post($url, $payload)->assertSessionHasErrors('month');
    expect($organization->run(fn() => MonthlyHourTarget::query()->count()))->toBe(1);
});

test('a malformed month path is not routed to a target mutation', function (): void {
    $user = User::factory()->withOrganization()->create();
    $url  = route('targetHours.months.update', [
        'organization' => $user->currentOrganization->slug,
        'month'        => '2026-99',
    ]);

    actingAs($user)->put($url, [
        'mode'                => 'per_workday',
        'per_workday_minutes' => 360,
    ])->assertNotFound();
});

test('invalid month targets return the sheet messages and save nothing', function (array $payload, array $errors): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-17 12:00:00 UTC'));
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    actingAs($user)->post(route('targetHours.months.store', ['organization' => $organization->slug]), $payload)
        ->assertInvalid($errors)
        ->assertSessionDoesntHaveErrors(array_diff(['month', 'month_total_hours', 'note'], array_keys($errors)));

    expect($organization->run(fn() => MonthlyHourTarget::query()->count()))->toBe(0);
})->with([
    'no month'    => [['month' => '', 'mode' => 'month_total', 'month_total_hours' => 120], ['month' => 'Pick a month.']],
    'empty hours' => [['month' => '2026-12', 'mode' => 'month_total', 'month_total_hours' => ''], ['month_total_hours' => 'Enter the hours for the month.']],
    'fraction'    => [['month' => '2026-12', 'mode' => 'month_total', 'month_total_hours' => 120.5], ['month_total_hours' => 'Use whole hours.']],
    'too many'    => [['month' => '2026-12', 'mode' => 'month_total', 'month_total_hours' => 553], ['month_total_hours' => 'More than 552h won’t fit in 23 workdays.']],
    'long note'   => [['month' => '2026-12', 'mode' => 'per_workday', 'per_workday_minutes' => 360, 'note' => str_repeat('a', 81)], ['note' => 'Use 80 characters or fewer.']],
]);

test('a month that is over can no longer be changed or removed', function (string $method, string $route): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-17 12:00:00 UTC'));
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    $target       = $organization->run(fn() => MonthlyHourTarget::factory()->create(['user_id' => $user->id, 'month' => '2026-10-01']));

    actingAs($user)
        ->{$method}(route($route, ['organization' => $organization->slug, 'month' => '2026-10']), ['mode' => 'per_workday', 'per_workday_minutes' => 360])
        ->assertSessionHasErrors(['month' => 'Choose a month from the current month or the next 11.']);

    expect($organization->run(fn() => $target->fresh()))
        ->target_minutes->toBe(480)
        ->trashed()->toBeFalse();
})->with([
    'change' => ['put', 'targetHours.months.update'],
    'remove' => ['delete', 'targetHours.months.destroy'],
]);

test('a target saved twice at the same time is refused the second time', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-17 12:00:00 UTC'));
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    MonthlyHourTarget::creating(function (MonthlyHourTarget $target): void {
        MonthlyHourTarget::withoutEvents(fn() => $target->replicate()->forceFill(['organization_id' => tenant()->id])->save());
    });

    actingAs($user)
        ->post(route('targetHours.months.store', ['organization' => $organization->slug]), ['month' => '2026-12', 'mode' => 'month_total', 'month_total_hours' => 120])
        ->assertSessionHasErrors(['month' => 'This month already has a target.']);
});
