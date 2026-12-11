<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Actions\ActivitySummary\MeasureFocusRuns;
use App\DTO\Dashboard\CompanyDashboardQueryDTO;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Models\ActivityFocusRun;
use App\Models\Organization;
use App\Support\MetricChange;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MeasureFocusTime
{
    public function __construct(
        private readonly ResolveMemberRoles $resolveMemberRoles,
        private readonly MeasureFocusRuns $measureFocusRuns,
    ) {}

    /** @return array<string, mixed> */
    public function handle(CompanyDashboardQueryDTO $query): array
    {
        $current  = $this->averagePerPerson($query->organization, $query->userIds, $query->window);
        $previous = $this->averagePerPerson($query->organization, $query->userIds, $query->previous);

        $companyAverage  = $this->average($current);
        $previousAverage = $this->average($previous);
        $roles           = $this->resolveMemberRoles->handle($query->organization, array_keys($current));

        $byTeam = $this->byTeam($current, $roles);

        return [
            'companyAverageSeconds' => $companyAverage,
            'change'                => MetricChange::difference(
                is_null($companyAverage) ? null : $companyAverage / 60,
                is_null($previousAverage) ? null : $previousAverage / 60,
            ),
            'byTeam' => $byTeam,
        ];
    }

    /**
     * @param array<int, int> $current
     * @param array<int, array{slug: string, name: string}> $roles
     *
     * @return list<array{slug: string, name: string, averageSeconds: int}>
     */
    private function byTeam(array $current, array $roles): array
    {
        $teams = [];

        foreach ($current as $userId => $seconds) {
            if (!isset($roles[$userId])) {
                continue;
            }

            $slug = $roles[$userId]['slug'];
            $teams[$slug] ??= ['slug' => $slug, 'name' => $roles[$userId]['name'], 'total' => 0, 'people' => 0];
            $teams[$slug]['total'] += $seconds;
            $teams[$slug]['people']++;
        }

        return array_values(collect($teams)
            ->map(fn(array $team) => [
                'slug'           => $team['slug'],
                'name'           => $team['name'],
                'averageSeconds' => (int) round($team['total'] / $team['people']),
            ])
            ->sortBy([['averageSeconds', 'desc'], ['name', 'asc']])
            ->all());
    }

    /** @param array<int, int> $perPerson */
    private function average(array $perPerson): ?int
    {
        return $perPerson === [] ? null : (int) round(array_sum($perPerson) / count($perPerson));
    }

    /**
     * @param list<int> $userIds
     *
     * @return array<int, int>
     */
    private function averagePerPerson(Organization $organization, array $userIds, DashboardWindowDTO $window): array
    {
        if ($userIds === []) {
            return [];
        }

        $format = new ActivityFocusRun()->getDateFormat();
        $split  = is_null($organization->activity_summarized_until)
            ? $window->from
            : CarbonImmutable::instance($organization->activity_summarized_until)->max($window->from)->min($window->to);

        [$day, $dayBindings] = DashboardWindowDTO::dayOf($window->daySpans(), 'started_at', $format);

        $runs = ActivityFocusRun::query()
            ->whereIn('user_id', $userIds)
            ->where('started_at', '>=', $window->from->format($format))
            ->where('started_at', '<', $split->format($format))
            ->toBase()
            ->select('user_id', 'started_at', 'seconds')
            ->unionAll($this->measureFocusRuns->handle($userIds, $split, $window->to));

        return DB::query()
            ->fromSub($runs, 'runs')
            ->selectRaw("user_id, $day as day, MAX(seconds) as longest", $dayBindings)
            ->groupBy('user_id', 'day')
            ->get()
            ->groupBy(fn(object $row) => (int) $row->user_id)
            ->map(fn(Collection $days) => (int) round($days->sum(fn(object $row) => (int) $row->longest) / $days->count()))
            ->all();
    }
}
