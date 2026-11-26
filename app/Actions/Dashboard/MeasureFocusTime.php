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
        $split  = $organization->activity_summarized_until === null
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

        $longest = [];

        DB::query()
            ->fromSub($runs, 'runs')
            ->selectRaw("user_id, {$day} as day, MAX(seconds) as longest", $dayBindings)
            ->groupBy('user_id', 'day')
            ->get()
            ->each(function (object $row) use (&$longest): void {
                $longest[(int) $row->user_id][] = (int) $row->longest;
            });

        return array_map(fn(array $days) => (int) round(array_sum($days) / count($days)), $longest);
    }
}
