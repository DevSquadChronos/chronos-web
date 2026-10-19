<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\DashboardWindowDTO;
use App\Models\Activity;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class MeasureTrackedTime
{
    public const int ACTIVITY_SAMPLE_SECONDS = 60;

    /**
     * @param array<int, int> $userIds
     * @param ?array<int, int> $projectIds
     *
     * @return array<int, array{trackedSeconds: int, manualSeconds: int, idleSeconds: int}>
     */
    public function perPerson(array $userIds, DashboardWindowDTO $window, ?array $projectIds = null): array
    {
        if ($userIds === []) {
            return [];
        }

        $totals      = $this->totals($userIds, $window, $projectIds);
        $idleSamples = $this->idleSamples($userIds, $window, $projectIds);

        $measured = [];

        foreach ($userIds as $userId) {
            $trackedSeconds = (int) ($totals->get($userId)->tracked_seconds ?? 0);

            $measured[$userId] = [
                'trackedSeconds' => $trackedSeconds,
                'manualSeconds'  => (int) ($totals->get($userId)->manual_seconds ?? 0),
                'idleSeconds'    => min(($idleSamples[$userId] ?? 0) * self::ACTIVITY_SAMPLE_SECONDS, $trackedSeconds),
            ];
        }

        return $measured;
    }

    /**
     * @param array<int, int> $userIds
     * @param ?array<int, int> $projectIds
     *
     * @return Collection<int, object{user_id: int, tracked_seconds: int|string, manual_seconds: int|string}>
     */
    private function totals(array $userIds, DashboardWindowDTO $window, ?array $projectIds): Collection
    {
        /** @var Collection<int, object{user_id: int, tracked_seconds: int|string, manual_seconds: int|string}> $totals */
        $totals = TimeEntry::query()
            ->forPeopleBetween($userIds, $window->from, $window->to, $projectIds)
            ->toBase()
            ->select('user_id')
            ->selectRaw('COALESCE(SUM(tracked_seconds), 0) as tracked_seconds')
            ->selectRaw('COALESCE(SUM(CASE WHEN manually_adjusted_at IS NOT NULL THEN tracked_seconds ELSE 0 END), 0) as manual_seconds')
            ->groupBy('user_id')
            ->get()
            ->keyBy(fn(object $row) => (int) $row->user_id);

        return $totals;
    }

    /**
     * @param array<int, int> $userIds
     * @param ?array<int, int> $projectIds
     *
     * @return array<int, int>
     */
    private function idleSamples(array $userIds, DashboardWindowDTO $window, ?array $projectIds): array
    {
        $format = new Activity()->getDateFormat();

        $sessions = TrackingSession::query()
            ->select('id', 'user_id')
            ->whereIn('user_id', $userIds)
            ->when($projectIds !== null, fn(Builder $query) => $query->whereIn('task_id', Task::query()->whereIn('project_id', $projectIds ?? [])->select('id')));

        return Activity::query()
            ->joinSub($sessions, 'sessions', 'sessions.id', '=', 'activities.tracking_session_id')
            ->where('activities.mouse_activity_percent', 0)
            ->where('activities.keyboard_activity_percent', 0)
            ->where('activities.captured_at', '>=', $window->from->format($format))
            ->where('activities.captured_at', '<', $window->to->format($format))
            ->toBase()
            ->selectRaw('sessions.user_id as user_id, COUNT(*) as samples')
            ->groupBy('sessions.user_id')
            ->get()
            ->mapWithKeys(fn(object $row) => [(int) $row->user_id => (int) $row->samples])
            ->all();
    }
}
