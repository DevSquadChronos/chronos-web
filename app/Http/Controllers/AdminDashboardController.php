<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Dashboard\AdminDashboardWidgets;
use App\Actions\Dashboard\BuildDashboardFilterOptions;
use App\Actions\Dashboard\ResolveDashboardFilters;
use App\Actions\Dashboard\ResolveDashboardVisibility;
use App\Actions\Dashboard\ResolveGetStartedChecklist;
use App\DTO\Dashboard\AdminDashboardQueryDTO;
use App\Enums\AdminDashboardWidget;
use App\Http\Requests\Dashboard\AdminDashboardRequest;
use App\Http\Requests\Dashboard\DismissGetStartedRequest;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator as LengthAwarePaginatorContract;
use Illuminate\Http\RedirectResponse;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\Response;
use Inertia\ScrollProp;

class AdminDashboardController
{
    public function __construct(private readonly AdminDashboardWidgets $widgets) {}

    public function index(
        AdminDashboardRequest $request,
        ResolveDashboardVisibility $resolveDashboardVisibility,
        ResolveDashboardFilters $resolveDashboardFilters,
        BuildDashboardFilterOptions $buildDashboardFilterOptions,
        ResolveGetStartedChecklist $checklist,
    ): Response {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user = $request->user();

        $visibility = $resolveDashboardVisibility->handle($organization, $user);

        $range             = $request->range();
        $projects          = $resolveDashboardFilters->projects($request->projectIds(), $visibility->projectIds);
        $projectVisibleIds = $buildDashboardFilterOptions->personVisibleIds($visibility->userIds, $projects);
        $roles             = $resolveDashboardFilters->roles($request->roleSlugs(), $visibility->canFilterByRole);
        $personVisibleIds  = $buildDashboardFilterOptions->roleVisibleIds($organization, $projectVisibleIds, $roles);
        $person            = $resolveDashboardFilters->person($request->personId(), $personVisibleIds, $organization);

        $query = new AdminDashboardQueryDTO(
            scope: $visibility->scope,
            range: $range,
            projectIds: $projects,
            roleSlugs: $roles,
            userId: $person,
            visibleProjectIds: $visibility->projectIds,
            visibleUserIds: $visibility->userIds,
        );

        return Inertia::render('dashboard/admin', [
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
            'getStarted'        => $checklist->handle($user, $organization),
            ...$this->deferredWidgets($query),
            ...$this->widgets->onDemand($query),
        ]);
    }

    public function destroyGetStarted(
        DismissGetStartedRequest $request,
        ResolveGetStartedChecklist $checklist,
    ): RedirectResponse {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user = $request->user();

        $checklist->ownerMembership($user, $organization)?->dismissGetStarted();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Checklist dismissed.')]);

        return back();
    }

    /** @return array<string, DeferProp|ScrollProp<LengthAwarePaginatorContract<int, array<string, mixed>>>> */
    private function deferredWidgets(AdminDashboardQueryDTO $query): array
    {
        return collect(AdminDashboardWidget::visibleIn($query->scope))
            ->mapWithKeys(fn(AdminDashboardWidget $widget) => [
                $widget->value => $widget === AdminDashboardWidget::TeamActivity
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
