<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Reports\BuildHoursByProject;
use App\Actions\Reports\BuildReportFilterOptions;
use App\Actions\Reports\ResolveReportQuery;
use App\Actions\Reports\ResolveReportWindow;
use App\DTO\Reports\ReportQueryDTO;
use App\Enums\ReportTab;
use App\Http\Requests\Reports\ReportsRequest;
use App\Models\Organization;
use App\Models\User;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\Response;

class ReportsController
{
    public function index(
        ReportsRequest $request,
        ResolveReportWindow $resolveReportWindow,
        ResolveReportQuery $resolveReportQuery,
        BuildReportFilterOptions $buildReportFilterOptions,
        BuildHoursByProject $buildHoursByProject,
    ): Response {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user   = $request->user();
        $window = $resolveReportWindow->handle($request->period(), $request->timezone(), $request->rangeStart(), $request->rangeEnd());
        $query  = $resolveReportQuery->handle(
            $organization,
            $user,
            $window,
            $request->tab(),
            $request->teamSlugs(),
            $request->personIds(),
            $request->projectIds(),
        );

        return Inertia::render('reports/index', [
            'period'            => $request->period(),
            'tab'               => $query->tab,
            'tabs'              => array_map(fn(ReportTab $tab) => ['value' => $tab->value, 'label' => $tab->label()], ReportTab::cases()),
            'window'            => $query->window->toArray(),
            'timezone'          => $query->window->timezone,
            'hasStoredTimezone' => $user->timezone !== null,
            'scope'             => $query->scope,
            'filters'           => [
                'teams'    => $query->roleSlugs ?? [],
                'people'   => array_map(fn(int $id) => (string) $id, $query->selectedPeopleIds),
                'projects' => array_map(fn(int $id) => (string) $id, $query->projectIds ?? []),
            ],
            ...$buildReportFilterOptions->handle($organization, $query),
            'hasPeople' => $query->hasPeople(),
            ...$this->overviewSections($organization, $query, $buildHoursByProject),
        ]);
    }

    /** @return array<string, DeferProp> */
    private function overviewSections(Organization $organization, ReportQueryDTO $query, BuildHoursByProject $buildHoursByProject): array
    {
        if ($query->tab !== ReportTab::Overview || !$query->hasPeople()) {
            return [];
        }

        return [
            'hoursByProject' => Inertia::defer(fn() => $buildHoursByProject->handle($organization, $query)->toArray(), 'hoursByProject', true),
        ];
    }
}
