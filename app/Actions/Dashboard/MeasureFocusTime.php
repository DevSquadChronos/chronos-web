<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\User;
use App\Support\MetricChange;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MeasureFocusTime
{
    /** A sample further than this from the previous one starts a new block. */
    private const int MAX_GAP_SECONDS = 90;

    public function __construct(private readonly ResolveMemberRoles $resolveMemberRoles) {}

    /** @return array<string, mixed> */
    public function handle(CompanyDashboardQueryDTO $query): array
    {
        $timezones = User::query()->whereKey($query->userIds)->get(['id', 'timezone'])
            ->mapWithKeys(fn(User $user) => [$user->id => $user->resolvedTimezone()])
            ->all();

        $current  = $this->averagePerPerson($query->organization, $query->userIds, $query->window, $timezones);
        $previous = $this->averagePerPerson($query->organization, $query->userIds, $query->previous, $timezones);

        $companyAverage  = $this->average($current);
        $previousAverage = $this->average($previous);
        $roles           = $this->resolveMemberRoles->handle($query->organization, array_keys($current));

        $byTeam = collect($current)
            ->filter(fn(int $seconds, int $userId) => isset($roles[$userId]))
            ->groupBy(fn(int $seconds, int $userId) => $roles[$userId]['slug'], preserveKeys: true)
            ->map(fn(Collection $people, string $slug) => [
                'slug'           => $slug,
                'name'           => $roles[(int) $people->keys()->first()]['name'],
                'averageSeconds' => (int) round((float) $people->avg()),
            ])
            ->sortBy([['averageSeconds', 'desc'], ['name', 'asc']])
            ->values()
            ->all();

        return [
            'companyAverageSeconds' => $companyAverage,
            'change'                => MetricChange::difference(
                $companyAverage === null ? null : $companyAverage / 60,
                $previousAverage === null ? null : $previousAverage / 60,
            ),
            'byTeam' => $byTeam,
        ];
    }

    /** @param array<int, int> $perPerson */
    private function average(array $perPerson): ?int
    {
        return $perPerson === [] ? null : (int) round(array_sum($perPerson) / count($perPerson));
    }

    /**
     * Each person's longest uninterrupted active block per local day, averaged over the days they worked.
     *
     * @param list<int> $userIds
     * @param array<int, string> $timezones
     *
     * @return array<int, int>
     */
    private function averagePerPerson(Organization $organization, array $userIds, DashboardWindowDTO $window, array $timezones): array
    {
        $longestPerDay = [];

        foreach ($this->blocks($organization, $userIds, $window) as $block) {
            $userId = (int) $block->user_id;
            $day    = CarbonImmutable::parse((string) $block->started_at, 'UTC')
                ->setTimezone($timezones[$userId] ?? 'UTC')
                ->toDateString();

            $longestPerDay[$userId][$day] = max($longestPerDay[$userId][$day] ?? 0, (int) $block->seconds);
        }

        return array_map(fn(array $days) => (int) round(array_sum($days) / count($days)), $longestPerDay);
    }

    /**
     * Gaps-and-islands over activity samples: consecutive active samples of a session form a block.
     *
     * @param list<int> $userIds
     *
     * @return Collection<int, object{user_id: int|string, started_at: string, seconds: int|string}>
     */
    private function blocks(Organization $organization, array $userIds, DashboardWindowDTO $window): Collection
    {
        if ($userIds === []) {
            return collect();
        }

        $format = new Activity()->getDateFormat();

        $samples = DB::table('activities')
            ->join('tracking_sessions', 'tracking_sessions.id', '=', 'activities.tracking_session_id')
            ->where('activities.organization_id', $organization->id)
            ->where('tracking_sessions.organization_id', $organization->id)
            ->whereIn('tracking_sessions.user_id', $userIds)
            ->where('activities.captured_at', '>=', $window->from->format($format))
            ->where('activities.captured_at', '<', $window->to->format($format))
            ->select('tracking_sessions.user_id', 'activities.tracking_session_id', 'activities.captured_at')
            ->selectRaw('GREATEST(activities.mouse_activity_percent, activities.keyboard_activity_percent) > 0 as is_active')
            ->selectRaw('LAG(activities.captured_at) OVER (PARTITION BY activities.tracking_session_id ORDER BY activities.captured_at) as previous_at')
            ->selectRaw('LAG(GREATEST(activities.mouse_activity_percent, activities.keyboard_activity_percent) > 0) OVER (PARTITION BY activities.tracking_session_id ORDER BY activities.captured_at) as previous_active');

        $grouped = DB::query()
            ->fromSub($samples, 'samples')
            ->select('user_id', 'tracking_session_id', 'captured_at', 'is_active')
            ->selectRaw(
                'SUM(CASE WHEN previous_at IS NULL OR previous_active = 0 OR TIMESTAMPDIFF(SECOND, previous_at, captured_at) > ? THEN 1 ELSE 0 END) OVER (PARTITION BY tracking_session_id ORDER BY captured_at) as block',
                [self::MAX_GAP_SECONDS],
            );

        /** @var Collection<int, object{user_id: int|string, started_at: string, seconds: int|string}> $blocks */
        $blocks = DB::query()
            ->fromSub($grouped, 'grouped')
            ->where('is_active', 1)
            ->groupBy('user_id', 'tracking_session_id', 'block')
            ->select('user_id')
            ->selectRaw('MIN(captured_at) as started_at')
            ->selectRaw('COUNT(*) * ? as seconds', [MeasureTrackedTime::ACTIVITY_SAMPLE_SECONDS])
            ->get();

        return $blocks;
    }
}
