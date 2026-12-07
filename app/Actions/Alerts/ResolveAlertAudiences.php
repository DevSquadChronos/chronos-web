<?php

declare(strict_types = 1);

namespace App\Actions\Alerts;

use App\Enums\AlertAudience;
use App\Models\Alert;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectUser;
use App\Models\Role;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ResolveAlertAudiences
{
    /**
     * Resolves who each alert applies to, with a fixed number of queries for the whole list.
     *
     * @param Collection<int, Alert> $alerts
     * @return array<int, array{projectsLabel: string, peopleLabel: string, reach: int, reachLabel: string}>
     */
    public function handle(Collection $alerts): array
    {
        if ($alerts->isEmpty()) {
            return [];
        }

        /** @var Organization $organization */
        $organization = tenant();

        /** @var Collection<int, string> $activeProjects */
        $activeProjects = Project::query()->active()->orderBy('name')->pluck('name', 'id');

        /** @var Collection<int, Collection<int, int>> $membersByProject */
        $membersByProject = ProjectUser::query()
            ->select(['project_id', 'user_id'])
            ->where('organization_id', $organization->id)
            ->whereIn('project_id', $activeProjects->keys())
            ->toBase()
            ->get()
            ->groupBy('project_id')
            ->map(fn(Collection $rows): Collection => $rows->pluck('user_id')->map(fn(mixed $id): int => (int) $id));

        /** @var Collection<int, int> $roleByMember */
        $roleByMember = DB::table('organization_user')
            ->where('organization_id', $organization->id)
            ->whereNull('deactivated_at')
            ->pluck('role_id', 'user_id')
            ->map(fn(mixed $id) => (int) $id);

        /** @var Collection<int, string> $roleNames */
        $roleNames = Role::query()->pluck('name', 'id');

        return $alerts->mapWithKeys(fn(Alert $alert) => [
            $alert->id => $this->describe($alert, $activeProjects, $membersByProject, $roleByMember, $roleNames),
        ])->all();
    }

    /**
     * @param Collection<int, string> $activeProjects
     * @param Collection<int, Collection<int, int>> $membersByProject
     * @param Collection<int, int> $roleByMember
     * @param Collection<int, string> $roleNames
     * @return array{projectsLabel: string, peopleLabel: string, reach: int, reachLabel: string}
     */
    private function describe(
        Alert $alert,
        Collection $activeProjects,
        Collection $membersByProject,
        Collection $roleByMember,
        Collection $roleNames,
    ): array {
        $pickedProjects = collect($alert->project_ids);
        $scopedProjects = $pickedProjects->isEmpty()
            ? $activeProjects
            : $activeProjects->only($pickedProjects->all());

        $members = $scopedProjects->keys()
            ->flatMap(fn(int $projectId) => $membersByProject->get($projectId, collect()))
            ->unique()
            ->filter(fn(int $userId) => $roleByMember->has($userId));

        $roleIds   = collect($alert->role_ids)->filter(fn(mixed $id) => $roleNames->has($id));
        $memberIds = collect($alert->member_ids)->filter(fn(mixed $id) => $roleByMember->has($id));

        $reach = match ($alert->audience) {
            AlertAudience::Everyone => $members->count(),
            AlertAudience::Teams    => $members->filter(fn(int $userId) => $roleIds->contains($roleByMember->get($userId)))->count(),
            AlertAudience::People   => $members->intersect($memberIds)->count(),
        };

        return [
            'projectsLabel' => $this->projectsLabel($pickedProjects->isEmpty(), $scopedProjects),
            'peopleLabel'   => $this->peopleLabel($alert->audience, $roleIds, $roleNames, $memberIds->count()),
            'reach'         => $reach,
            'reachLabel'    => $this->peopleCount($reach),
        ];
    }

    /** @param Collection<int, string> $scopedProjects */
    private function projectsLabel(bool $allProjects, Collection $scopedProjects): string
    {
        return match (true) {
            $allProjects                   => __('All active projects'),
            $scopedProjects->isEmpty()     => __('No active projects'),
            $scopedProjects->count() === 1 => $scopedProjects->first(),
            default                        => __(':count projects', ['count' => $scopedProjects->count()]),
        };
    }

    /**
     * @param Collection<int, mixed> $roleIds
     * @param Collection<int, string> $roleNames
     */
    private function peopleLabel(AlertAudience $audience, Collection $roleIds, Collection $roleNames, int $memberCount): string
    {
        return match ($audience) {
            AlertAudience::Everyone => __('Everyone'),
            AlertAudience::Teams    => $roleIds->isEmpty()
                ? __('No teams')
                : $roleIds->map(fn(mixed $id) => $roleNames->get($id))->implode(', '),
            AlertAudience::People => $memberCount === 0 ? __('No one') : $this->peopleCount($memberCount),
        };
    }

    private function peopleCount(int $count): string
    {
        return $count === 1 ? __('1 person') : __(':count people', ['count' => $count]);
    }
}
