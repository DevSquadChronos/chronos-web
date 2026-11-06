<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Reports\HoursByProjectDTO;
use App\DTO\Reports\ReportQueryDTO;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * @phpstan-import-type ProjectRow from HoursByProjectDTO
 * @phpstan-import-type PersonRow from HoursByProjectDTO
 * @phpstan-import-type Slice from HoursByProjectDTO
 */
class BuildHoursByProject
{
    private const int CHART_PROJECTS = 5;

    public function __construct(private readonly ResolveProjectPendingSync $resolveProjectPendingSync) {}

    public function handle(Organization $organization, ReportQueryDTO $query): HoursByProjectDTO
    {
        $rows = $this->trackedSeconds($query);

        $totalSeconds = (int) $rows->sum('seconds');

        if ($totalSeconds === 0) {
            return new HoursByProjectDTO(0, 0, 0, [], [], []);
        }

        $projectNames = $this->projectNames($rows);
        $people       = $this->people($rows);
        $roles        = $this->roleNames($organization, $people);

        $byProject     = $rows->groupBy('project_id');
        $projectShares = $this->shares($byProject->map(fn(Collection $group): int => (int) $group->sum('seconds'))->all());

        $projects = $byProject
            ->map(fn(Collection $group, int | string $projectId) => $this->projectRow((int) $projectId, $group, $projectNames, $people, $roles, $projectShares[$projectId]))
            ->sort($this->bySecondsThenName(...))
            ->values()
            ->all();

        return new HoursByProjectDTO(
            totalSeconds: $totalSeconds,
            pendingSeconds: array_sum(array_column(array_column($projects, 'sync'), 'pendingSeconds')),
            peopleCount: $rows->pluck('user_id')->unique()->count(),
            slices: $this->slices($projects),
            projects: $projects,
            people: $this->personRows($rows, $projectNames, $people, $roles),
        );
    }

    /**
     * Tracked seconds per project and person, limited to what the viewer can see. A product manager's time is limited to
     * the projects they can see, like the Team dashboard.
     *
     * @return Collection<int, object{project_id: int|string, user_id: int|string, seconds: int|string}>
     */
    private function trackedSeconds(ReportQueryDTO $query): Collection
    {
        /** @var Collection<int, object{project_id: int|string, user_id: int|string, seconds: int|string}> $rows */
        $rows = TimeEntry::query()
            ->forPeopleBetween($query->peopleIds, $query->window->from, $query->window->to, $query->projectIds ?? $query->visibleProjectIds)
            ->withoutPto()
            ->toBase()
            ->select('project_id', 'user_id')
            ->selectRaw('SUM(tracked_seconds) as seconds')
            ->groupBy('project_id', 'user_id')
            ->havingRaw('SUM(tracked_seconds) > 0')
            ->get();

        return $rows;
    }

    /**
     * @param Collection<int, object{project_id: int|string, user_id: int|string, seconds: int|string}> $rows
     * @return array<int, string>
     */
    private function projectNames(Collection $rows): array
    {
        /** @var array<int, string> $names */
        $names = Project::query()->whereIn('id', $rows->pluck('project_id')->unique())->pluck('name', 'id')->all();

        return $names;
    }

    /**
     * @param Collection<int, object{project_id: int|string, user_id: int|string, seconds: int|string}> $rows
     * @return Collection<int, User>
     */
    private function people(Collection $rows): Collection
    {
        return User::query()
            ->whereIn('id', $rows->pluck('user_id')->unique())
            ->get(['id', 'name', 'avatar'])
            ->keyBy('id');
    }

    /**
     * @param Collection<int, User> $people
     * @return array<int, string>
     */
    private function roleNames(Organization $organization, Collection $people): array
    {
        /** @var array<int, string> $roles */
        $roles = OrganizationUser::query()
            ->where('organization_user.organization_id', $organization->id)
            ->whereIn('organization_user.user_id', $people->keys()->all())
            ->join('roles', 'roles.id', '=', 'organization_user.role_id')
            ->pluck('roles.name', 'organization_user.user_id')
            ->all();

        return $roles;
    }

    /**
     * @param Collection<int, object{project_id: int|string, user_id: int|string, seconds: int|string}> $group
     * @param array<int, string> $projectNames
     * @param Collection<int, User> $people
     * @param array<int, string> $roles
     * @return ProjectRow
     */
    private function projectRow(int $projectId, Collection $group, array $projectNames, Collection $people, array $roles, int $share): array
    {
        $seconds      = (int) $group->sum('seconds');
        $peopleShares = $this->shares($group->pluck('seconds', 'user_id')->map(fn(int | string $value): int => (int) $value)->all());

        return [
            'id'          => $projectId,
            'name'        => $projectNames[$projectId] ?? 'Unknown',
            'seconds'     => $seconds,
            'share'       => $share,
            'peopleCount' => $group->count(),
            'sync'        => $this->sync($projectId, $seconds),
            'people'      => $group
                ->map(fn(object $row) => [
                    'id'      => (int) $row->user_id,
                    'name'    => $people[(int) $row->user_id]->name ?? 'Unknown',
                    'avatar'  => $people[(int) $row->user_id]->avatar ?? null,
                    'role'    => $roles[(int) $row->user_id] ?? null,
                    'seconds' => (int) $row->seconds,
                    'share'   => $peopleShares[(int) $row->user_id],
                ])
                ->sort($this->bySecondsThenName(...))
                ->values()
                ->all(),
        ];
    }

    /** @return array{status: string, pendingSeconds: int} */
    private function sync(int $projectId, int $seconds): array
    {
        $pendingSeconds = $this->resolveProjectPendingSync->handle($projectId, $seconds);

        return ['status' => $pendingSeconds > 0 ? 'pending' : 'synced', 'pendingSeconds' => $pendingSeconds];
    }

    /**
     * @param Collection<int, object{project_id: int|string, user_id: int|string, seconds: int|string}> $rows
     * @param array<int, string> $projectNames
     * @param Collection<int, User> $people
     * @param array<int, string> $roles
     * @return array<int, PersonRow>
     */
    private function personRows(Collection $rows, array $projectNames, Collection $people, array $roles): array
    {
        return $rows
            ->groupBy('user_id')
            ->map(function (Collection $group, int | string $userId) use ($projectNames, $people, $roles): array {
                $seconds       = (int) $group->sum('seconds');
                $projectShares = $this->shares($group->pluck('seconds', 'project_id')->map(fn(int | string $value): int => (int) $value)->all());
                $projects      = $group
                    ->map(fn(object $row) => [
                        'id'      => (int) $row->project_id,
                        'name'    => $projectNames[(int) $row->project_id] ?? 'Unknown',
                        'seconds' => (int) $row->seconds,
                        'share'   => $projectShares[(int) $row->project_id],
                    ])
                    ->sort($this->bySecondsThenName(...))
                    ->values()
                    ->all();

                return [
                    'id'           => (int) $userId,
                    'name'         => $people[(int) $userId]->name ?? 'Unknown',
                    'avatar'       => $people[(int) $userId]->avatar ?? null,
                    'role'         => $roles[(int) $userId] ?? null,
                    'seconds'      => $seconds,
                    'projectCount' => count($projects),
                    'mainProject'  => ['id' => $projects[0]['id'], 'name' => $projects[0]['name']],
                    'projects'     => $projects,
                ];
            })
            ->sort($this->bySecondsThenName(...))
            ->values()
            ->all();
    }

    /**
     * @param array{seconds: int, name: string} $a
     * @param array{seconds: int, name: string} $b
     */
    private function bySecondsThenName(array $a, array $b): int
    {
        return $b['seconds'] <=> $a['seconds'] ?: $a['name'] <=> $b['name'];
    }

    /**
     * @param array<int, ProjectRow> $projects
     * @return array<int, Slice>
     */
    private function slices(array $projects): array
    {
        return array_map(
            fn(array $project) => [
                'key'        => (string) $project['id'],
                'label'      => $project['name'],
                'seconds'    => $project['seconds'],
                'percentage' => $project['share'],
            ],
            array_slice($projects, 0, self::CHART_PROJECTS),
        );
    }

    /**
     * Whole percentages that add up to exactly 100 (largest remainder), so rounded shares never total 99 or 101.
     *
     * @param array<int|string, int> $seconds
     * @return array<int|string, int>
     */
    private function shares(array $seconds): array
    {
        $total = array_sum($seconds);

        $exact = array_map(fn(int $value): float => $value / $total * 100, $seconds);
        $whole = array_map(intval(...), $exact);

        $missing = 100 - array_sum($whole);

        $byRemainder = array_keys($exact);
        usort($byRemainder, fn(int | string $a, int | string $b): int => ($exact[$b] - $whole[$b]) <=> ($exact[$a] - $whole[$a]) ?: $seconds[$b] <=> $seconds[$a]);

        foreach (array_slice($byRemainder, 0, $missing) as $key) {
            $whole[$key]++;
        }

        return $whole;
    }
}
