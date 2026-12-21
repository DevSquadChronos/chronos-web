<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Dashboard\BuildDashboardExportRows;
use App\Actions\Dashboard\BuildDashboardFilterOptions;
use App\Actions\Dashboard\ResolveTeamDashboardQuery;
use App\Actions\Dashboard\TeamDashboardWidgets;
use App\DTO\Dashboard\TeamDashboardQueryDTO;
use App\Enums\TeamDashboardWidget;
use App\Http\Requests\Dashboard\TeamDashboardRequest;
use App\Models\Organization;
use App\Models\User;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

readonly class TeamDashboardController
{
    public function __construct(private ResolveTeamDashboardQuery $resolveTeamDashboardQuery) {}

    public function index(
        TeamDashboardRequest $request,
        TeamDashboardWidgets $widgets,
        BuildDashboardFilterOptions $buildDashboardFilterOptions,
    ): Response {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user  = $request->user();
        $query = $this->query($request);

        return Inertia::render('dashboard/team', [
            'period'            => $query->window->period,
            'window'            => $query->window->toArray(),
            'timezone'          => $query->window->timezone,
            'hasStoredTimezone' => $user->timezone !== null,
            'scope'             => $query->scope,
            'filters'           => [
                'projects' => array_map(fn(int $id): string => (string) $id, $query->projectIds ?? []),
                'roles'    => $query->roleSlugs ?? [],
                'people'   => array_map(fn(int $id): string => (string) $id, $query->selectedPeopleIds),
            ],
            'projectOptions'         => fn() => $buildDashboardFilterOptions->projectOptions($query->visibleProjectIds),
            'roleOptions'            => fn() => $buildDashboardFilterOptions->roleOptions(),
            'personOptions'          => fn() => $buildDashboardFilterOptions->personOptions($organization, $query->offeredPeopleIds),
            'canViewTeamScreencasts' => $query->canViewTeamScreencasts(),
            ...$this->deferredWidgets($widgets, $query),
        ]);
    }

    public function export(TeamDashboardRequest $request, BuildDashboardExportRows $export): StreamedResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $query = $this->query($request);

        return $export->download(
            "chronos-team-time-{$query->window->startDate}-{$query->window->endDate}.csv",
            $organization,
            $query->peopleIds,
            $query->timeProjectIds,
            $query->window,
            includePerson: true,
        );
    }

    private function query(TeamDashboardRequest $request): TeamDashboardQueryDTO
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user = $request->user();

        return $this->resolveTeamDashboardQuery->handle(
            $organization,
            $user,
            $request->window(),
            $request->projectIds(),
            $request->roleSlugs(),
            $request->peopleIds(),
        );
    }

    /** @return array<string, DeferProp> */
    private function deferredWidgets(TeamDashboardWidgets $widgets, TeamDashboardQueryDTO $query): array
    {
        return collect(TeamDashboardWidget::cases())
            ->reject(fn(TeamDashboardWidget $widget): bool => $widget === TeamDashboardWidget::RecentScreencasts && !$query->canViewTeamScreencasts())
            ->mapWithKeys(fn(TeamDashboardWidget $widget): array => [
                $widget->value => Inertia::defer(
                    fn() => $widgets->resolve($widget, $query),
                    $widget->group(),
                    true,
                ),
            ])
            ->all();
    }
}
