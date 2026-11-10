<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Reports\BuildOverviewReport;
use App\Actions\Reports\BuildReportFilterOptions;
use App\Actions\Reports\BuildTodayReport;
use App\Actions\Reports\DownloadOverviewCsv;
use App\Actions\Reports\ResolveReportQuery;
use App\Actions\Reports\ResolveReportWindow;
use App\DTO\Reports\ReportQueryDTO;
use App\DTO\Reports\TodayQueryDTO;
use App\Enums\OverviewExport;
use App\Enums\ReportTab;
use App\Http\Requests\Reports\ReportsExportRequest;
use App\Http\Requests\Reports\ReportsRequest;
use App\Http\Resources\Reports\TodayRowResource;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsController
{
    public function __construct(
        private readonly ResolveReportWindow $resolveReportWindow,
        private readonly ResolveReportQuery $resolveReportQuery,
    ) {}

    public function index(
        ReportsRequest $request,
        BuildReportFilterOptions $buildReportFilterOptions,
        BuildOverviewReport $buildOverviewReport,
        BuildTodayReport $buildTodayReport,
    ): Response {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user  = $request->user();
        $query = $this->query($request);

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
            ...($query->tab === ReportTab::Overview && $query->hasPeople()
                ? ['overview' => Inertia::defer(fn() => $buildOverviewReport->handle($query)->toArray())]
                : []),
            ...$this->todayProps($organization, $query, $buildTodayReport),
        ]);
    }

    public function export(
        ReportsExportRequest $request,
        OverviewExport $export,
        BuildOverviewReport $buildOverviewReport,
        DownloadOverviewCsv $downloadOverviewCsv,
    ): StreamedResponse {
        $query = $this->query($request);

        return $downloadOverviewCsv->handle(
            $export,
            $buildOverviewReport->handle($query),
            $request->sortColumn(),
            $request->sortDirection(),
            "chronos-{$export->value}-{$query->window->startDate}-{$query->window->endDate}.csv",
        );
    }

    private function query(ReportsRequest $request): ReportQueryDTO
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user = $request->user();

        return $this->resolveReportQuery->handle(
            $organization,
            $user,
            $this->resolveReportWindow->handle($request->period(), $request->timezone(), $request->rangeStart(), $request->rangeEnd()),
            $request->tab(),
            $request->teamSlugs(),
            $request->personIds(),
            $request->projectIds(),
        );
    }

    /**
     * The Today tab always shows the current day: the report period does not apply, the team, person and project filters do.
     *
     * @return array<string, DeferProp>
     */
    private function todayProps(Organization $organization, ReportQueryDTO $query, BuildTodayReport $buildTodayReport): array
    {
        if ($query->tab !== ReportTab::Today) {
            return [];
        }

        $todayQuery = new TodayQueryDTO(
            visibleUserIds: $query->offeredPeopleIds ?? $query->visiblePeopleIds,
            visibleProjectIds: $query->visibleProjectIds,
            projectIds: $query->projectIds,
            roleSlugs: $query->roleSlugs,
            userIds: $query->selectedPeopleIds,
        );

        return [
            'today' => Inertia::defer(fn(): array => TodayRowResource::collection(
                $buildTodayReport->handle($organization, $todayQuery, CarbonImmutable::instance(now())),
            )->resolve()),
        ];
    }
}
