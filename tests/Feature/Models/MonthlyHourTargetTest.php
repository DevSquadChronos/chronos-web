<?php

declare(strict_types = 1);

use App\Models\MonthlyHourTarget;
use App\Models\Organization;
use App\Models\User;

test('a per-workday target is the daily goal itself', function (): void {
    $target = MonthlyHourTarget::factory()->perWorkday(450)->make(['organization_id' => 1, 'user_id' => 1, 'month' => '2026-09-01']);

    expect($target->workdayDivisor())->toBe(1)
        ->and($target->dailyGoalSeconds())->toEqual(27_000.0);
});

test('a month total target is spread over the weekdays of its month', function (string $month, int $hours, int $workdays, float $dailyGoalSeconds): void {
    $target = MonthlyHourTarget::factory()->monthTotal($hours)->make(['organization_id' => 1, 'user_id' => 1, 'month' => $month]);

    expect($target->workdayDivisor())->toBe($workdays)
        ->and($target->dailyGoalSeconds())->toEqualWithDelta($dailyGoalSeconds, 0.001);
})->with([
    'february 2026, an even split'    => ['2026-02-01', 160, 20, 28_800.0],
    'september 2026, an uneven split' => ['2026-09-01', 100, 22, 16_363.636],
]);

test('forUserMonth finds only the given user target for the given month', function (): void {
    $organization = Organization::factory()->create();
    $member       = User::factory()->create();
    $other        = User::factory()->create();

    $target = $organization->run(function () use ($member, $other): MonthlyHourTarget {
        MonthlyHourTarget::factory()->create(['user_id' => $member->id, 'month' => '2026-08-01']);
        MonthlyHourTarget::factory()->create(['user_id' => $other->id, 'month' => '2026-09-01']);

        return MonthlyHourTarget::factory()->create(['user_id' => $member->id, 'month' => '2026-09-01']);
    });

    $found = $organization->run(fn() => MonthlyHourTarget::query()->forUserMonth($member, '2026-09-01')->pluck('id')->all());

    expect($found)->toBe([$target->id]);
});
