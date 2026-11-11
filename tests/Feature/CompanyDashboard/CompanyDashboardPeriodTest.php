<?php

declare(strict_types = 1);

use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\DashboardPeriod;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-05 12:00:00', 'UTC'));
});

test('each preset resolves its window and the window it is compared with', function (?string $period, string $start, string $end, string $previousStart, string $previousEnd): void {
    $owner = User::factory()->withOrganization()->create(['timezone' => 'UTC']);

    actingAs($owner)
        ->get(companyDashboardUrl($owner->currentOrganization, $period === null ? [] : ['period' => $period]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('dashboard/company')
            ->where('window.startDate', $start)
            ->where('window.endDate', $end)
            ->where('previous.startDate', $previousStart)
            ->where('previous.endDate', $previousEnd));
})->with([
    'default is this month' => [null, '2026-11-01', '2026-11-05', '2026-10-01', '2026-10-05'],
    'today'                 => ['today', '2026-11-05', '2026-11-05', '2026-11-04', '2026-11-04'],
    'this week (Monday)'    => ['week', '2026-11-02', '2026-11-05', '2026-10-26', '2026-10-29'],
    'this month'            => ['month', '2026-11-01', '2026-11-05', '2026-10-01', '2026-10-05'],
    'last 30 days'          => ['30d', '2026-10-07', '2026-11-05', '2026-09-07', '2026-10-06'],
    'unsupported preset'    => ['yesterday', '2026-11-01', '2026-11-05', '2026-10-01', '2026-10-05'],
]);

test('this month on the 31st is compared with the whole previous month when it is shorter', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-03-31 12:00:00', 'UTC'));
    $owner = User::factory()->withOrganization()->create(['timezone' => 'UTC']);

    actingAs($owner)
        ->get(companyDashboardUrl($owner->currentOrganization, ['period' => 'month']))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('previous.startDate', '2026-02-01')
            ->where('previous.endDate', '2026-02-28'));
});

test('a custom range is compared with the same number of days right before it', function (): void {
    $owner = User::factory()->withOrganization()->create(['timezone' => 'UTC']);

    actingAs($owner)
        ->get(companyDashboardUrl($owner->currentOrganization, ['period' => 'range', 'start' => '2026-10-28', 'end' => '2026-11-05']))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('window.days', 9)
            ->where('previous.startDate', '2026-10-19')
            ->where('previous.endDate', '2026-10-27'));
});

test('a custom range longer than 45 days or ending in the future is rejected', function (string $start, string $end): void {
    $owner = User::factory()->withOrganization()->create(['timezone' => 'UTC']);

    actingAs($owner)
        ->get(companyDashboardUrl($owner->currentOrganization, ['period' => 'range', 'start' => $start, 'end' => $end]))
        ->assertSessionHasErrors('end');
})->with([
    'too long'  => ['2026-09-01', '2026-11-05'],
    'in future' => ['2026-11-01', '2026-11-06'],
]);

test('the window counts weekdays including today, at least one', function (string $start, string $end, int $weekdays): void {
    $window = DashboardWindowDTO::forDates(DashboardPeriod::Range, $start, $end, 'UTC');

    expect($window->weekdays())->toBe($weekdays);
})->with([
    'monday to thursday' => ['2026-11-02', '2026-11-05', 4],
    'full two weeks'     => ['2026-10-26', '2026-11-08', 10],
    'weekend only'       => ['2026-11-07', '2026-11-08', 1],
]);
