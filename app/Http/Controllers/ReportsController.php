<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Reports\ActivityBaseline\BuildActivityBaselineReport;
use App\Actions\Reports\BuildHoursByProject;
use App\Actions\Reports\BuildManualEditLogEntry;
use App\Actions\Reports\BuildManualTimeSummary;
use App\Actions\Reports\BuildOverviewReport;
use App\Actions\Reports\BuildReportFilterOptions;
use App\Actions\Reports\BuildTodayReport;
use App\Actions\Reports\DownloadOverviewCsv;
use App\Actions\Reports\QueryManualEditLog;
use App\Actions\Reports\ResolveReportQuery;
use App\Actions\Reports\ResolveReportWindow;
use App\DTO\Reports\ManualEditLogEntryDTO;
use App\DTO\Reports\ReportQueryDTO;
use App\DTO\Reports\TodayQueryDTO;
use App\Enums\OverviewExport;
use App\Enums\ReportTab;
use App\Http\Requests\Reports\ReportsExportRequest;
use App\Http\Requests\Reports\ReportsRequest;
use App\Http\Resources\Reports\BaselineRowResource;
use App\Http\Resources\Reports\TodayRowResource;
use App\Models\Organization;
use App\Models\TimeEntryAdjustment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsController
{
    private const int EDIT_LOG_PER_PAGE = 25;

    public function __construct(
        private readonly ResolveReportWindow $resolveReportWindow,
        private readonly ResolveReportQuery $resolveReportQuery,
    ) {}

    public function index(
        ReportsRequest $request,
        BuildReportFilterOptions $buildReportFilterOptions,
        BuildOverviewReport $buildOverviewReport,
        BuildHoursByProject $buildHoursByProject,
        BuildTodayReport $buildTodayReport,
        BuildActivityBaselineReport $buildActivityBaselineReport,
        BuildManualTimeSummary $buildManualTimeSummary,
        QueryManualEditLog $queryManualEditLog,
        BuildManualEditLogEntry $buildManualEditLogEntry,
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
            ...$this->overviewSections($organization, $query, $buildOverviewReport, $buildHoursByProject),
            ...$this->todayProps($organization, $query, $buildTodayReport),
            ...$this->baselineProps($user, $query, $buildActivityBaselineReport),
            ...$this->manualTimeProps($query, $buildManualTimeSummary, $queryManualEditLog, $buildManualEditLogEntry),
        ]);
    }

    /** @return array<string, DeferProp> */
    private function overviewSections(
        Organization $organization,
        ReportQueryDTO $query,
        BuildOverviewReport $buildOverviewReport,
        BuildHoursByProject $buildHoursByProject,
    ): array {
        if ($query->tab !== ReportTab::Overview || !$query->hasPeople()) {
            return [];
        }

        return [
            'overview'       => Inertia::defer(fn() => $buildOverviewReport->handle($query)->toArray()),
            'hoursByProject' => Inertia::defer(fn() => $buildHoursByProject->handle($organization, $query)->toArray(), 'hoursByProject', true),
        ];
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

    /** @return array<string, DeferProp> */
    private function baselineProps(User $user, ReportQueryDTO $query, BuildActivityBaselineReport $buildActivityBaselineReport): array
    {
        if ($query->tab !== ReportTab::ActivityBaseline) {
            return [];
        }

        return [
            'baseline' => Inertia::defer(fn(): array => BaselineRowResource::collection(
                $buildActivityBaselineReport->handle($user, $query),
            )->resolve()),
        ];
    }

    /** @return array<string, DeferProp> */
    private function manualTimeProps(
        ReportQueryDTO $query,
        BuildManualTimeSummary $buildManualTimeSummary,
        QueryManualEditLog $queryManualEditLog,
        BuildManualEditLogEntry $buildManualEditLogEntry,
    ): array {
        if ($query->tab !== ReportTab::ManualTime || !$query->hasPeople()) {
            return [];
        }

        return [
            'manualTimeSummary' => Inertia::defer(fn() => $buildManualTimeSummary->handle($query)->toArray(), 'manual-time'),
            'manualEditLog'     => Inertia::defer(fn() => $this->manualEditLog($query, $queryManualEditLog, $buildManualEditLogEntry), 'manual-time'),
        ];
    }

    /** @return LengthAwarePaginator<int, ManualEditLogEntryDTO> */
    private function manualEditLog(ReportQueryDTO $query, QueryManualEditLog $queryManualEditLog, BuildManualEditLogEntry $buildManualEditLogEntry): LengthAwarePaginator
    {
        $page = $queryManualEditLog->handle($query)
            ->paginate(self::EDIT_LOG_PER_PAGE, pageName: 'log_page')
            ->withQueryString();

        $names = User::query()
            ->whereKey(collect($page->items())->flatMap(fn(TimeEntryAdjustment $adjustment) => [$adjustment->user_id, $adjustment->getAttribute('entry_user_id')])->unique()->all())
            ->pluck('name', 'id')
            ->all();

        return $page->through(fn(TimeEntryAdjustment $adjustment) => $buildManualEditLogEntry->handle($adjustment, $query->window->timezone, $names));
    }
}
