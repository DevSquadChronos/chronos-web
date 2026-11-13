<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\Actions\Dashboard\SweepActivitySamples;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\DTO\Reports\ReportQueryDTO;
use App\Models\Activity;
use Illuminate\Support\Facades\DB;

class MeasureOverviewActivity
{
    public function __construct(private readonly SweepActivitySamples $sweepActivitySamples) {}

    /**
     * @return array{activity: array<int, array<string, float>>, flagActivity: array<int, array<string, float>>, idle: array<int, array<string, float>>}
     */
    public function handle(ReportQueryDTO $query): array
    {
        $measured = ['activity' => [], 'flagActivity' => [], 'idle' => []];
        $userIds  = $query->peopleIds;

        if ($userIds === []) {
            return $measured;
        }

        $window     = $query->window;
        $projectIds = $query->projectIds ?? $query->visibleProjectIds;

        $samples = $this->sweepActivitySamples->handle($userIds, $window, $projectIds, $query->visibleProjectIds, sampleColumns: [
            'day'      => DashboardWindowDTO::dayOf($window->daySpans(), 'activities.captured_at', new Activity()->getDateFormat()),
            'activity' => ['GREATEST(activities.mouse_activity_percent, activities.keyboard_activity_percent)', []],
        ]);

        DB::query()
            ->fromSub($samples, 'samples')
            ->whereNotNull('day')
            ->selectRaw('user_id, day')
            ->selectRaw('AVG(CASE WHEN measured = 1 THEN activity END) as activity')
            ->selectRaw('AVG(activity) as flag_activity')
            ->selectRaw('COALESCE(SUM(CASE WHEN covered = 1 THEN idle END), 0) as idle')
            ->groupBy('user_id', 'day')
            ->orderBy('day')
            ->get()
            ->each(function (object $row) use (&$measured): void {
                $userId = (int) $row->user_id;
                $day    = (string) $row->day;

                $measured['flagActivity'][$userId][$day] = (float) $row->flag_activity;
                $measured['idle'][$userId][$day]         = (float) $row->idle;

                if ($row->activity !== null) {
                    $measured['activity'][$userId][$day] = (float) $row->activity;
                }
            });

        return $measured;
    }
}
