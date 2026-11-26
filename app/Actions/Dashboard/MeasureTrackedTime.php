<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Actions\ActivitySummary\ReadActivitySlots;
use App\Builders\TimeEntriesBuilder;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Models\ActivitySlot;
use App\Models\Organization;
use App\Models\TimeEntry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MeasureTrackedTime
{
    public const int ACTIVITY_SAMPLE_SECONDS = 60;

    public function __construct(private readonly ReadActivitySlots $readActivitySlots) {}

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
        /** @var Organization $organization */
        $organization = tenant();

        [$inProjects, $projectBindings] = ActivitySlot::inProjects('project_id', $projectIds);
        [$covered, $coveredBindings]    = ActivitySlot::coveredBy($projectIds);

        $parts = $this->readActivitySlots->handle(
            $organization,
            $userIds,
            $window->from,
            $window->to,
            fn(Builder $slots) => $slots
                ->whereRaw("{$inProjects} AND {$covered}", [...$projectBindings, ...$coveredBindings])
                ->selectRaw('user_id, SUM(idle_units) as idle_units, SUM(meeting_samples) as meeting_samples')
                ->groupBy('user_id'),
            $includeRunning,
            byHour: true,
        );

        return DB::query()
            ->fromSub($parts, 'parts')
            ->selectRaw('user_id, COALESCE(SUM(idle_units), 0) * ? / 100 as idle_seconds, COALESCE(SUM(meeting_samples), 0) * ? as meeting_seconds', [self::ACTIVITY_SAMPLE_SECONDS, self::ACTIVITY_SAMPLE_SECONDS])
            ->groupBy('user_id')
            ->get()
            ->mapWithKeys(fn(object $row) => [(int) $row->user_id => [
                'idleSeconds'    => (float) $row->idle_seconds,
                'meetingSeconds' => (float) $row->meeting_seconds,
            ]])
            ->all();
    }
}
