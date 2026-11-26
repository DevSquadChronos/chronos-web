<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Support\MetricChange;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class RankCompanyProjects
{
    private const int TOP = 6;

    public function __construct(private readonly ResolveMemberRoles $resolveMemberRoles) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(CompanyDashboardQueryDTO $query, ?int $limit = self::TOP): array
    {
        $current  = $this->secondsByProjectAndPerson($query->userIds, $query->window, $query->projectIds);
        $previous = $this->secondsByProjectAndPerson($query->userIds, $query->previous, $query->projectIds)
            ->groupBy('project_id')
            ->map(fn(Collection $rows) => $rows->sum('seconds'));

        $total     = $current->sum('seconds');
        $byProject = $current->groupBy('project_id');
        $roles     = $this->resolveMemberRoles->handle($query->organization, $query->userIds);

        $top = $byProject
            ->map(fn(Collection $rows, int $projectId) => ['projectId' => $projectId, 'seconds' => (int) $rows->sum('seconds'), 'rows' => $rows])
            ->sortByDesc('seconds')
            ->when($limit !== null, fn(Collection $projects) => $projects->take($limit));

        $names = Project::query()->whereKey($top->keys()->all())->pluck('name', 'id');

        return [
            'totalProjects' => $byProject->count(),
            'rows'          => $top->map(fn(array $project) => [
                'projectId'      => $project['projectId'],
                'name'           => (string) $names->get($project['projectId'], ''),
                'team'           => $this->dominantTeam($project['rows'], $roles),
                'trackedSeconds' => $project['seconds'],
                'sharePercent'   => $total === 0 ? 0.0 : round($project['seconds'] / $total * 100, 1),
                'change'         => MetricChange::percent($project['seconds'], (float) $previous->get($project['projectId'], 0)),
                'people'         => $project['rows']->pluck('user_id')->unique()->count(),
            ])->values()->all(),
        ];
    }

    /**
     * @param list<int> $userIds
     * @param ?array<int, int> $projectIds
     *
     * @return Collection<int, object{project_id: int, user_id: int, seconds: int}>
     */
    private function secondsByProjectAndPerson(array $userIds, DashboardWindowDTO $window, ?array $projectIds): Collection
    {
        $format = new TimeEntry()->getDateFormat();
        $now    = CarbonImmutable::now()->lessThan($window->to) ? CarbonImmutable::now() : $window->to;

        /** @var Collection<int, object{project_id: int, user_id: int, seconds: int}> $rows */
        $rows = TimeEntry::query()
            ->forPeopleBetween($userIds, $window->from, $window->to, $projectIds)
            ->toBase()
            ->select('project_id', 'user_id')
            ->selectRaw('COALESCE(SUM(CASE WHEN ended_at IS NULL THEN GREATEST(TIMESTAMPDIFF(SECOND, started_at, ?), 0) ELSE tracked_seconds END), 0) as seconds', [$now->format($format)])
            ->groupBy('project_id', 'user_id')
            ->get()
            ->map(fn(object $row) => (object) [
                'project_id' => (int) $row->project_id,
                'user_id'    => (int) $row->user_id,
                'seconds'    => (int) $row->seconds,
            ]);

        return $rows;
    }

    /**
     * @param Collection<int, object{project_id: int, user_id: int, seconds: int}> $rows
     * @param array<int, array{slug: string, name: string, active: bool, expectedWeeklyHours: float}> $roles
     */
    private function dominantTeam(Collection $rows, array $roles): ?string
    {
        $team = $rows
            ->filter(fn(object $row) => isset($roles[$row->user_id]))
            ->groupBy(fn(object $row) => $roles[$row->user_id]['name'])
            ->map(fn(Collection $teamRows) => $teamRows->sum('seconds'))
            ->sortDesc()
            ->keys()
            ->first();

        return $team === null ? null : (string) $team;
    }
}
