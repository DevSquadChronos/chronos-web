<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Builders\TimeEntriesBuilder;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Models\Activity;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class MeasureTrackedTime
{
    public const int ACTIVITY_SAMPLE_SECONDS = 60;

    /**
     * @param array<int, int> $userIds
     * @param ?array<int, int> $projectIds
     * @param bool $includeRunning Counts a running entry's elapsed time and its activity; the External API only reports finished entries.
     * @param bool $withActivity Skips the activity scan, the costly part, when only tracked and manual seconds are read; idle and meeting seconds are then 0.
     *
     * @return array<int, array{trackedSeconds: int, manualSeconds: int, idleSeconds: int, meetingSeconds: int}>
     */
    public function perPerson(array $userIds, DashboardWindowDTO $window, ?array $projectIds = null, bool $includeRunning = true, bool $withPto = true, bool $withActivity = true): array
    {
        if ($userIds === []) {
            return [];
        }

        $totals          = $this->totals($userIds, $window, $projectIds, $includeRunning, $withPto);
        $activitySeconds = $withActivity ? $this->activitySeconds($userIds, $window, $projectIds, $includeRunning) : [];

        $measured = [];

        foreach ($userIds as $userId) {
            $trackedSeconds = (int) ($totals->get($userId)->tracked_seconds ?? 0);

            $measured[$userId] = [
                'trackedSeconds' => $trackedSeconds,
                'manualSeconds'  => (int) ($totals->get($userId)->manual_seconds ?? 0),
                'idleSeconds'    => max(0, min((int) round($activitySeconds[$userId]['idleSeconds'] ?? 0.0), $trackedSeconds)),
                'meetingSeconds' => max(0, min((int) round($activitySeconds[$userId]['meetingSeconds'] ?? 0.0), $trackedSeconds)),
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
    private function totals(array $userIds, DashboardWindowDTO $window, ?array $projectIds, bool $includeRunning, bool $withPto): Collection
    {
        $format = new TimeEntry()->getDateFormat();
        $now    = CarbonImmutable::now()->lessThan($window->to) ? CarbonImmutable::now() : $window->to;

        /** @var Collection<int, object{user_id: int, tracked_seconds: int|string, manual_seconds: int|string}> $totals */
        $totals = TimeEntry::query()
            ->forPeopleBetween($userIds, $window->from, $window->to, $projectIds)
            ->when(!$withPto, fn(TimeEntriesBuilder $query) => $query->withoutPto())
            ->unless($includeRunning, fn(TimeEntriesBuilder $query) => $query->whereNotNull('ended_at'))
            ->toBase()
            ->select('user_id')
            ->selectRaw('COALESCE(SUM(CASE WHEN ended_at IS NULL THEN GREATEST(TIMESTAMPDIFF(SECOND, started_at, ?), 0) ELSE tracked_seconds END), 0) as tracked_seconds', [$now->format($format)])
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
     * @return array<int, array{idleSeconds: float, meetingSeconds: float}>
     */
    private function activitySeconds(array $userIds, DashboardWindowDTO $window, ?array $projectIds, bool $includeRunning): array
    {
        $format      = new Activity()->getDateFormat();
        $entryFormat = new TimeEntry()->getDateFormat();

        $sessions = TrackingSession::query()
            ->select('id', 'user_id')
            ->forPeopleOnProjects($userIds, $projectIds);

        $withinTrackedTime = TimeEntry::query()
            ->whereColumn('time_entries.user_id', 'sessions.user_id')
            ->whereColumn('time_entries.started_at', '<=', 'activities.captured_at')
            ->where('time_entries.started_at', '<', $window->to->format($entryFormat))
            ->where(fn(TimeEntriesBuilder $query) => $query
                ->whereNull('time_entries.ended_at')
                ->orWhere('time_entries.ended_at', '>', $window->from->format($entryFormat)))
            ->where(fn(TimeEntriesBuilder $query) => $query
                ->when($includeRunning, fn(TimeEntriesBuilder $query) => $query->whereNull('time_entries.ended_at'))
                ->orWhereColumn('time_entries.ended_at', '>', 'activities.captured_at'))
            ->when($projectIds !== null, fn(TimeEntriesBuilder $query) => $query->whereIn('time_entries.project_id', $projectIds ?? []));

        return Activity::query()
            ->joinSub($sessions, 'sessions', 'sessions.id', '=', 'activities.tracking_session_id')
            ->whereExists($withinTrackedTime)
            ->where('activities.captured_at', '>=', $window->from->format($format))
            ->where('activities.captured_at', '<', $window->to->format($format))
            ->toBase()
            ->selectRaw('sessions.user_id as user_id, COALESCE(SUM(CASE WHEN activities.meeting_app IS NULL THEN (100 - GREATEST(activities.mouse_activity_percent, activities.keyboard_activity_percent)) / 100 * ? ELSE 0 END), 0) as idle_seconds', [self::ACTIVITY_SAMPLE_SECONDS])
            ->selectRaw('COALESCE(SUM(CASE WHEN activities.meeting_app IS NOT NULL THEN ? ELSE 0 END), 0) as meeting_seconds', [self::ACTIVITY_SAMPLE_SECONDS])
            ->groupBy('sessions.user_id')
            ->get()
            ->mapWithKeys(fn(object $row) => [(int) $row->user_id => [
                'idleSeconds'    => (float) $row->idle_seconds,
                'meetingSeconds' => (float) $row->meeting_seconds,
            ]])
            ->all();
    }
}
