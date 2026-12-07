<?php

declare(strict_types = 1);

use App\Support\TargetHours\DefaultDailyTarget;

test('weekly hours spread over the five workdays and rounded up to the next half hour', function (float $weeklyHours, int $minutes): void {
    expect(DefaultDailyTarget::fromWeeklyHours($weeklyHours))->toBe($minutes);
})->with([
    'standard week'          => [40.0, 480],
    'rounds 8h24 up'         => [42.0, 510],
    'half hours'             => [36.5, 450],
    'already on a half hour' => [37.5, 450],
    'above the largest goal' => [80.0, 720],
    'below the smallest'     => [0.5, 60],
    'no hours'               => [0.0, 60],
]);
