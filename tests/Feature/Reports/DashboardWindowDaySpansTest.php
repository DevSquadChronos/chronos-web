<?php

declare(strict_types = 1);

use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\DashboardPeriod;
use Carbon\CarbonImmutable;

test('day spans list every date of the window ascending, weekends included', function (): void {
    $window = DashboardWindowDTO::forDates(DashboardPeriod::Range, '2026-10-23', '2026-10-26', 'UTC');

    $spans = $window->daySpans();

    expect(array_column($spans, 'date'))->toBe(['2026-10-23', '2026-10-24', '2026-10-25', '2026-10-26'])
        ->and(array_column($spans, 'isWeekend'))->toBe([false, true, true, false])
        ->and($spans[0]['from']->toDateTimeString())->toBe('2026-10-23 00:00:00')
        ->and($spans[0]['to']->toDateTimeString())->toBe('2026-10-24 00:00:00');
});

test('day spans start at local midnight converted to UTC across a DST change', function (): void {
    $window = DashboardWindowDTO::forDates(DashboardPeriod::Range, '2026-10-31', '2026-11-02', 'America/New_York');

    $spans = $window->daySpans();

    expect($spans[0]['from']->toDateTimeString())->toBe('2026-10-31 04:00:00')
        ->and($spans[1]['from']->toDateTimeString())->toBe('2026-11-01 04:00:00')
        ->and($spans[1]['to']->toDateTimeString())->toBe('2026-11-02 05:00:00')
        ->and($spans[2]['to']->toDateTimeString())->toBe('2026-11-03 05:00:00')
        ->and($spans[0]['from']->timezoneName)->toBe('UTC');
});

test('an ended workday ends where the next local day starts when midnight is skipped', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-04-28 12:00', 'UTC'));

    $workdays = DashboardWindowDTO::forDates(DashboardPeriod::Range, '2026-04-23', '2026-04-27', 'Africa/Cairo')->endedWorkdays();

    $friday = collect($workdays)->firstWhere('date', '2026-04-24');

    expect($friday['from']->toDateTimeString())->toBe('2026-04-23 22:00:00')
        ->and($friday['to']->toDateTimeString())->toBe('2026-04-24 21:00:00');
});

test('the local date of a column shifts by the window offset when no DST change falls inside it', function (): void {
    $window = DashboardWindowDTO::forDates(DashboardPeriod::Range, '2026-10-05', '2026-10-09', 'America/New_York');

    expect(DashboardWindowDTO::dayOf($window->daySpans(), 'captured_at', 'Y-m-d H:i:s'))
        ->toBe(['DATE(DATE_ADD(captured_at, INTERVAL ? SECOND))', [-14400]]);
});

test('the local date of a column falls back to one branch per day across a DST change', function (): void {
    $window = DashboardWindowDTO::forDates(DashboardPeriod::Range, '2026-10-31', '2026-11-02', 'America/New_York');

    expect(DashboardWindowDTO::dayOf($window->daySpans(), 'captured_at', 'Y-m-d H:i:s'))
        ->toBe(DashboardWindowDTO::dayCase($window->daySpans(), 'captured_at', 'Y-m-d H:i:s'));
});
