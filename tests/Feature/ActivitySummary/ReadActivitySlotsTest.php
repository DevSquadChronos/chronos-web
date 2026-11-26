<?php

declare(strict_types = 1);

use App\Actions\ActivitySummary\ReadActivitySlots;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** @return array{samples: int, activity: int, from_summary: int} */
function readSlotTotals(Organization $organization, User $person): array
{
    return $organization->run(function () use ($organization, $person): array {
        $parts = app(ReadActivitySlots::class)->handle(
            $organization->fresh() ?? $organization,
            [$person->id],
            CarbonImmutable::parse('2026-10-19', 'UTC'),
            CarbonImmutable::parse('2026-10-30', 'UTC'),
            fn(Builder $slots) => $slots->selectRaw('SUM(samples) as samples, SUM(activity_sum) as activity'),
        );

        $totals = DB::query()->fromSub($parts, 'parts')->selectRaw('SUM(samples) as samples, SUM(activity) as activity')->first();

        return ['samples' => (int) $totals?->samples, 'activity' => (int) $totals?->activity, 'from_summary' => (int) DB::table('activity_slots')->where('organization_id', $organization->id)->count()];
    });
}

test('the read joins summarized slots before the mark, today included, with live rows after it, with the same totals wherever the mark falls', function (): void {
    ['organization' => $organization, 'project' => $apollo] = reportsOrganization();
    $person                                                 = reportsMember($organization, 'Rita Read');
    $session                                                = baselineSession($organization, $person, $apollo);
    trackActivity($session, '2026-10-20 10:00', 30, 70);
    trackActivity($session, '2026-10-28 10:00', 30, 40);
    trackActivity($session, '2026-10-29 10:00', 30, 90);

    $live = readSlotTotals($organization, $person);

    summarizeActivityUntil($organization, '2026-10-28 10:15:00');
    $midDay = readSlotTotals($organization, $person);

    summarizeActivityUntil($organization, '2026-10-29 10:15:00');
    $today = readSlotTotals($organization, $person);

    expect($live)->toBe(['samples' => 90, 'activity' => 6000, 'from_summary' => 0])
        ->and(array_slice($midDay, 0, 2))->toBe(['samples' => 90, 'activity' => 6000])
        ->and(array_slice($today, 0, 2))->toBe(['samples' => 90, 'activity' => 6000])
        ->and($midDay['from_summary'])->toBeGreaterThan(0);
});

test('sums divided in SQL round exactly like the average of the samples', function (int ...$peaks): void {
    $values = implode(' UNION ALL ', array_map(fn(int $peak) => "SELECT {$peak} AS peak", $peaks));

    $row = DB::selectOne("SELECT AVG(peak) AS average, SUM(peak) / COUNT(*) AS divided, ROUND(AVG(peak)) AS rounded_average, ROUND(SUM(peak) / COUNT(*)) AS rounded_divided FROM ({$values}) AS samples");

    expect((string) $row->divided)->toBe((string) $row->average)
        ->and((string) $row->rounded_divided)->toBe((string) $row->rounded_average);
})->with([
    'thirds'        => [1, 1, 2],
    'sevenths'      => [1, 0, 0, 0, 0, 0, 0],
    'half'          => [62, 63],
    'just under .5' => [62, 62, 63, 62, 63, 62, 63, 62, 62],
    'single'        => [100],
]);
