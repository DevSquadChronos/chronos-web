<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Dashboard\DashboardWindowDTO;
use App\Models\Activity;
use App\Models\Task;
use App\Models\TrackingSession;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class ResolveActivityBaseline
{
    public const int BASELINE_DAYS = 56;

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

        $format      = new Activity()->getDateFormat();
        $periodStart = CarbonImmutable::parse($window->startDate, $window->timezone)->startOfDay();

        $sessions = TrackingSession::query()
            ->select('id', 'user_id')
            ->whereIn('user_id', $userIds)
            ->when($visibleProjectIds !== null, fn(Builder $query) => $query->whereIn('task_id', Task::query()->whereIn('project_id', $visibleProjectIds ?? [])->select('id')));

        return Activity::query()
            ->joinSub($sessions, 'sessions', 'sessions.id', '=', 'activities.tracking_session_id')
            ->where('activities.captured_at', '>=', $periodStart->subDays(self::BASELINE_DAYS)->utc()->format($format))
            ->where('activities.captured_at', '<', $periodStart->utc()->format($format))
            ->toBase()
            ->selectRaw('sessions.user_id as user_id, ROUND(AVG(GREATEST(activities.mouse_activity_percent, activities.keyboard_activity_percent))) as usual')
            ->groupBy('sessions.user_id')
            ->get()
            ->mapWithKeys(fn(object $row) => [(int) $row->user_id => (int) $row->usual])
            ->all();
    }
}
