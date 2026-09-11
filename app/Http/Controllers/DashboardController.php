<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Dashboard\BuildDashboardFilterOptions;
use App\Actions\Dashboard\DashboardWidgets;
use App\Actions\Dashboard\ResolveDashboardFilters;
use App\Actions\Dashboard\ResolveDashboardVisibility;
use App\DTO\Dashboard\DashboardQueryDTO;
use App\Enums\DashboardWidget;
use App\Http\Requests\DashboardRequest;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\Project;
use App\Models\Task;
use App\Support\DefaultOrganizationRoles;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController
{
    public function __construct(private readonly DashboardWidgets $widgets) {}

    public function __invoke(
        DashboardRequest $request,
        ResolveDashboardVisibility $resolveDashboardVisibility,
        ResolveDashboardFilters $resolveDashboardFilters,
        BuildDashboardFilterOptions $buildDashboardFilterOptions,
    ): Response {
        /** @var Organization $organization */
        $organization = tenant();

        $visibility = $resolveDashboardVisibility->handle($organization, auth()->user());

        $range             = $request->range();
        $projects          = $resolveDashboardFilters->projects($request->projectIds(), $visibility->projectIds);
        $projectVisibleIds = $buildDashboardFilterOptions->personVisibleIds($visibility->userIds, $projects);
        $roles             = $resolveDashboardFilters->roles($request->roleSlugs(), $visibility->canFilterByRole);
        $personVisibleIds  = $buildDashboardFilterOptions->roleVisibleIds($organization, $projectVisibleIds, $roles);
        $person            = $resolveDashboardFilters->person($request->personId(), $personVisibleIds, $organization);

        $query = new DashboardQueryDTO(
            scope: $visibility->scope,
            range: $range,
            projectIds: $projects,
            roleSlugs: $roles,
            userId: $person,
            visibleProjectIds: $visibility->projectIds,
            visibleUserIds: $visibility->userIds,
        );

        return Inertia::render('dashboard', [
            'range'   => $range,
            'scope'   => $visibility->scope,
            'filters' => [
                'projects' => array_map(fn(int $id) => (string) $id, $projects ?? []),
                'roles'    => $roles ?? [],
                'person'   => $person !== null ? (string) $person : null,
            ],
            ...$buildDashboardFilterOptions->handle($organization, $visibility->projectIds, $personVisibleIds),
            'canFilterByPerson' => $visibility->canFilterByPerson,
            'canFilterByRole'   => $visibility->canFilterByRole,
            'getStarted'        => $this->getStarted($organization),
            ...$this->deferredWidgets($query),
            ...$this->widgets->onDemand($query),
        ]);
    }

    /** @return ?array{projectCreated: bool, taskAdded: bool, teamInvited: bool} */
    private function getStarted(Organization $organization): ?array
    {
        $isOwner = auth()->user()?->organizationRole($organization)?->slug === DefaultOrganizationRoles::OWNER;

        if (!$isOwner) {
            return null;
        }

        return [
            'projectCreated' => Project::query()->exists(),
            'taskAdded'      => Task::query()->exists(),
            'teamInvited'    => $organization->users()->count() > 1
                || OrganizationInvitation::query()->where('organization_id', $organization->id)->exists(),
        ];
    }

    /** @return array<string, DeferProp> */
    private function deferredWidgets(DashboardQueryDTO $query): array
    {
        return collect(DashboardWidget::visibleIn($query->scope))
            ->mapWithKeys(fn(DashboardWidget $widget) => [
                $widget->value => Inertia::defer(
                    fn() => $this->widgets->resolve($widget, $query),
                    $widget->value,
                    true,
                ),
            ])
            ->all();
    }
}
