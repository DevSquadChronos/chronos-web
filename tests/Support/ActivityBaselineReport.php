<?php

declare(strict_types = 1);

namespace Tests\Support;

use App\Models\Organization;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/**
 * Helpers shared only by the Activity baseline tab tests.
 */
final class ActivityBaselineReport
{
    /** @var array<string, string> */
    public const array MONDAY = ['period' => 'range', 'start' => '2026-10-19', 'end' => '2026-10-19'];

    /** @param array<string, mixed> $query */
    public static function url(Organization | string $organization, array $query = []): string
    {
        $slug = $organization instanceof Organization ? $organization->slug : $organization;

        return route('reports.index', ['organization' => $slug, 'tab' => 'activity-baseline', ...$query]);
    }

    /**
     * The deferred `baseline` rows of the Reports page, fetched the way the tab loads them.
     *
     * @param array<string, mixed> $query
     * @return array<int, array<string, mixed>>
     */
    public static function rows(User $viewer, array $query = self::MONDAY, ?Organization $organization = null): array
    {
        actingAs($viewer);

        $url  = self::url($organization ?? $viewer->currentOrganization, $query);
        $page = get($url)->assertOk()->viewData('page');

        /** @var array<int, array<string, mixed>> $rows */
        $rows = get($url, [
            'X-Inertia-Version'           => $page['version'],
            'X-Inertia-Partial-Component' => 'reports/index',
            'X-Inertia-Partial-Data'      => 'baseline',
        ])->viewData('page')['props']['baseline'];

        return $rows;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    public static function rowOf(array $rows, User $member): array
    {
        $row = collect($rows)->firstWhere('userId', $member->id);

        expect($row)->not->toBeNull();

        return $row;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<int, array{date: string, start: string, end: string, activity: int}>
     */
    public static function periods(array $row): array
    {
        return array_map(fn(array $period): array => [
            'date'     => $period['date'],
            'start'    => $period['start'],
            'end'      => $period['end'],
            'activity' => $period['activity'],
        ], $row['flaggedPeriods']);
    }
}
