<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\Actions\ActivitySummary\ReadActivitySlots;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Models\ActivitySlot;
use App\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ResolveActivityBaseline
{
    public const int BASELINE_DAYS = 56;

    public function __construct(private readonly ReadActivitySlots $readActivitySlots) {}

    /**
     * @param array<int, int> $userIds
     * @param ?array<int, int> $visibleProjectIds
     * @return array<int, int>
     */
    public function handle(array $userIds, DashboardWindowDTO $window, ?array $visibleProjectIds): array
    {
        if ($userIds === []) {
            return [];
        }

        /** @var Organization $organization */
        $organization = tenant();
        $periodStart  = CarbonImmutable::parse($window->startDate, $window->timezone)->startOfDay()->utc();

        [$inVisible, $visibleBindings] = ActivitySlot::inProjects('project_id', $visibleProjectIds);

        $parts = $this->readActivitySlots->handle(
            $organization,
            $userIds,
            $periodStart->subDays(self::BASELINE_DAYS),
            $periodStart,
            fn(Builder $slots) => $slots
                ->selectRaw("user_id, SUM(CASE WHEN {$inVisible} THEN activity_sum END) as activity, SUM(CASE WHEN {$inVisible} THEN samples END) as samples", [...$visibleBindings, ...$visibleBindings])
                ->groupBy('user_id'),
            byHour: true,
        );

        return DB::query()
            ->fromSub($parts, 'parts')
            ->selectRaw('user_id, ROUND(SUM(activity) / SUM(samples)) as usual')
            ->groupBy('user_id')
            ->get()
            ->filter(fn(object $row) => $row->usual !== null)
            ->mapWithKeys(fn(object $row) => [(int) $row->user_id => (int) $row->usual])
            ->all();
    }
}
