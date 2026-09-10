<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Dashboard\BuildDashboardFilterOptions;
use App\Actions\Dashboard\DashboardWidgets;
use App\Actions\Dashboard\ResolveDashboardVisibility;
use App\DTO\Dashboard\DashboardQueryDTO;
use App\Enums\DashboardWidget;
use App\Http\Requests\DashboardRequest;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Contracts\Pagination\LengthAwarePaginator as LengthAwarePaginatorContract;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\Response;
use Inertia\ScrollProp;

class DashboardController
{
    public function __construct(private readonly DashboardWidgets $widgets) {}

    public function __invoke(
        DashboardRequest $request,
        ResolveDashboardVisibility $resolveDashboardVisibility,
        BuildDashboardFilterOptions $buildDashboardFilterOptions,
    ): Response {
        /** @var Organization $organization */
        $organization = tenant();

        $visibility = $resolveDashboardVisibility->handle($organization, auth()->user());

        $range            = $request->range();
        $project          = $request->project($visibility->projectIds);
        $personVisibleIds = $buildDashboardFilterOptions->personVisibleIds($visibility->userIds, $project);
        $person           = $request->person($personVisibleIds);
        $role             = $request->role($visibility->canFilterByRole);

        $query = new DashboardQueryDTO(
            scope: $visibility->scope,
            range: $range,
            projectId: $project,
            roleSlug: $role,
            userId: $person,
            visibleProjectIds: $visibility->projectIds,
            visibleUserIds: $visibility->userIds,
        );

        return Inertia::render('dashboard', [
            'range'   => $range,
            'scope'   => $visibility->scope,
            'filters' => [
                'project' => $project !== null ? (string) $project : null,
                'role'    => $role,
                'person'  => $person !== null ? (string) $person : null,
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
        $isOwner   = auth()->user()?->isOwnerOf($organization) ?? false;
        $dismissed = session()->get($this->getStartedSessionKey($organization)) === true;

        if (!$isOwner || $dismissed) {
            return null;
        }

        return [
            'projectCreated' => Project::query()->exists(),
            'taskAdded'      => Task::query()->exists(),
            'teamInvited'    => $organization->users()->count() > 1
                || OrganizationInvitation::query()->where('organization_id', $organization->id)->exists(),
        ];
    }

    private function getStartedSessionKey(Organization $organization): string
    {
        return "dashboard.get-started-dismissed.{$organization->id}";
    }

    /** @return array<string, DeferProp|ScrollProp<LengthAwarePaginatorContract<int, array<string, mixed>>>> */
    private function deferredWidgets(DashboardQueryDTO $query): array
    {
        return collect(DashboardWidget::visibleIn($query->scope))
            ->mapWithKeys(fn(DashboardWidget $widget) => [
                $widget->value => $widget === DashboardWidget::TeamActivity
                    ? Inertia::scroll(fn() => $this->widgets->teamActivity($query))
                        ->matchOn('data.userId')
                        ->defer($widget->value)
                    : Inertia::defer(
                        fn() => $this->widgets->resolve($widget, $query),
                        $widget->value,
                        true,
                    ),
            ])
            ->all();
    }
}
