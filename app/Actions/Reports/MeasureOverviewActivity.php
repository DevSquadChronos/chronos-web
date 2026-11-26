<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\Actions\ActivitySummary\ReadActivitySlots;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\DTO\Reports\ReportQueryDTO;
use App\Models\ActivitySlot;
use App\Models\Organization;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class MeasureOverviewActivity
{
    public function __construct(private readonly ReadActivitySlots $readActivitySlots) {}

    /**
     * @return array{activity: array<int, array<string, float>>, flagActivity: array<int, array<string, float>>, idle: array<int, array<string, float>>, meeting: array<int, array<string, float>>}
     */
    public function handle(ReportQueryDTO $query): array
    {
        $measured = ['activity' => [], 'flagActivity' => [], 'idle' => [], 'meeting' => []];
        $userIds  = $query->peopleIds;

        if ($userIds === []) {
            return $measured;
        }

        /** @var Organization $organization */
        $organization = tenant();
        $window       = $query->window;
        $projectIds   = $query->projectIds ?? $query->visibleProjectIds;

        [$inMeasured, $measuredBindings] = ActivitySlot::inProjects('project_id', $projectIds);
        [$inVisible, $visibleBindings]   = ActivitySlot::inProjects('project_id', $query->visibleProjectIds);
        [$covered, $coveredBindings]     = ActivitySlot::coveredBy($projectIds);
        [$day, $dayBindings]             = DashboardWindowDTO::dayOf($window->daySpans(), 'slot_start', new ActivitySlot()->getDateFormat());

        $parts = $this->readActivitySlots->handle(
            $organization,
            $userIds,
            $window->from,
            $window->to,
            fn(Builder $slots) => $slots
                ->selectRaw("user_id, {$day} as day", $dayBindings)
                ->selectRaw("SUM(CASE WHEN {$inMeasured} THEN activity_sum END) as measured_activity, SUM(CASE WHEN {$inMeasured} THEN samples END) as measured_samples", [...$measuredBindings, ...$measuredBindings])
                ->selectRaw("SUM(CASE WHEN {$inVisible} THEN activity_sum END) as visible_activity, SUM(CASE WHEN {$inVisible} THEN samples END) as visible_samples", [...$visibleBindings, ...$visibleBindings])
                ->selectRaw("SUM(CASE WHEN {$inMeasured} AND {$covered} THEN idle_units END) as idle_units, SUM(CASE WHEN {$inMeasured} AND {$covered} THEN meeting_samples END) as meeting_samples", [...$measuredBindings, ...$coveredBindings, ...$measuredBindings, ...$coveredBindings])
                ->groupBy('user_id', 'day'),
            byHour: collect($window->daySpans())->every(fn(array $span) => $span['from']->minute === 0 && $span['to']->minute === 0),
        );

        DB::query()
            ->fromSub($parts, 'parts')
            ->selectRaw('user_id, day')
            ->selectRaw('SUM(measured_activity) / SUM(measured_samples) as activity')
            ->selectRaw('SUM(visible_activity) / SUM(visible_samples) as flag_activity')
            ->selectRaw('COALESCE(SUM(idle_units), 0) * 60 / 100 as idle')
            ->selectRaw('COALESCE(SUM(meeting_samples), 0) * 60 as meeting')
            ->groupBy('user_id', 'day')
            ->orderBy('day')
            ->get()
            ->each(function (object $row) use (&$measured): void {
                if ($row->flag_activity === null) {
                    return;
                }

                $userId = (int) $row->user_id;
                $day    = (string) $row->day;

                $measured['flagActivity'][$userId][$day] = (float) $row->flag_activity;
                $measured['idle'][$userId][$day]         = (float) $row->idle;
                $measured['meeting'][$userId][$day]      = (float) $row->meeting;

                if ($row->activity !== null) {
                    $measured['activity'][$userId][$day] = (float) $row->activity;
                }
            });

        return $measured;
    }
}
