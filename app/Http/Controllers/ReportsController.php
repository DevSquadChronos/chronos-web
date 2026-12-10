<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Reports\ActivityBaseline\BuildActivityBaselineReport;
use App\Actions\Reports\BuildAppsMeetingsReport;
use App\Actions\Reports\BuildEstimatesReport;
use App\Actions\Reports\BuildHoursByProject;
use App\Actions\Reports\BuildManualEditLogEntry;
use App\Actions\Reports\BuildManualTimeSummary;
use App\Actions\Reports\BuildMeetingTimeCsv;
use App\Actions\Reports\BuildMeetingTimeReport;
use App\Actions\Reports\BuildOverviewReport;
use App\Actions\Reports\BuildPaidTimeOffReport;
use App\Actions\Reports\BuildReportFilterOptions;
use App\Actions\Reports\BuildSuspiciousActivityReport;
use App\Actions\Reports\BuildTodayReport;
use App\Actions\Reports\DownloadOverviewCsv;
use App\Actions\Reports\QueryManualEditLog;
use App\Actions\Reports\ResolveReportQueryFromRequest;
use App\Actions\Reports\WriteEstimatesCsv;
use App\DTO\Reports\ManualEditLogEntryDTO;
use App\DTO\Reports\ReportQueryDTO;
use App\DTO\Reports\TodayQueryDTO;
use App\Enums\EstimateGroup;
use App\Enums\OverviewExport;
use App\Enums\ReportTab;
use App\Http\Requests\Reports\ReportsExportRequest;
use App\Http\Requests\Reports\ReportsRequest;
use App\Http\Resources\Reports\BaselineRowResource;
use App\Http\Resources\Reports\TodayRowResource;
use App\Jobs\ExportEstimatesJob;
use App\Models\JiraTask;
use App\Models\Organization;
use App\Models\SuspiciousActivityEvent;
use App\Models\TimeEntryAdjustment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsController
{
    private const int EDIT_LOG_PER_PAGE = 25;

    public function __construct(private readonly ResolveReportQueryFromRequest $resolveReportQuery) {}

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
        BuildPaidTimeOffReport $buildPaidTimeOffReport,
        BuildEstimatesReport $buildEstimatesReport,
        BuildAppsMeetingsReport $buildAppsMeetingsReport,
        BuildSuspiciousActivityReport $buildSuspiciousActivityReport,
    ): Response {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user  = $request->user();
        $query = $this->resolveQuery($request, $request->tab());

        return Inertia::render('reports/index', [
            'period'            => $request->period(),
            'tab'               => $query->tab,
            'tabs'              => array_map(fn(ReportTab $tab) => ['value' => $tab->value, 'label' => $tab->label()], $this->visibleTabs($user)),
            'window'            => $query->window->toArray(),
            'timezone'          => $query->window->timezone,
            'hasStoredTimezone' => !is_null($user->timezone),
            'scope'             => $query->scope,
            'filters'           => [
                'teams'    => $query->roleSlugs ?? [],
                'people'   => array_map(fn(int $id) => (string) $id, $query->selectedPeopleIds),
                'projects' => array_map(fn(int $id) => (string) $id, $query->projectIds ?? []),
            ],
            ...$buildReportFilterOptions->handle($organization, $query),
            'hasPeople'            => $query->hasPeople(),
            'estimateGroup'        => $request->estimateGroup(),
            'estimatesExportLimit' => (int) config('reports.estimates_export.sync_limit'),
            'estimates'            => $query->tab === ReportTab::Estimates
                ? fn() => $buildEstimatesReport->handle($query, $request->estimateGroup())
                : null,
            ...$this->overviewSections($organization, $query, $buildOverviewReport, $buildHoursByProject),
            ...$this->todayProps($organization, $query, $buildTodayReport),
            ...$this->baselineProps($user, $query, $buildActivityBaselineReport),
            ...$this->manualTimeProps($query, $buildManualTimeSummary, $queryManualEditLog, $buildManualEditLogEntry),
            ...$this->paidTimeOffProps($query, $buildPaidTimeOffReport),
            ...$this->appsMeetingsProps($query, $buildAppsMeetingsReport),
            ...$this->suspiciousActivityProps($query, $buildSuspiciousActivityReport),
        ]);
    }

    public function exportMeetings(ReportsRequest $request, BuildMeetingTimeReport $buildMeetingTimeReport, BuildMeetingTimeCsv $buildMeetingTimeCsv): StreamedResponse
    {
        $query = $this->resolveQuery($request, ReportTab::AppsMeetings);

        return $buildMeetingTimeCsv->handle("meetings-{$query->window->startDate}-{$query->window->endDate}.csv", $buildMeetingTimeReport->handle($query));
    }

    public function exportEstimates(ReportsRequest $request, BuildEstimatesReport $buildEstimatesReport, WriteEstimatesCsv $writeEstimatesCsv): StreamedResponse
    {
        $query = $this->resolveQuery($request, ReportTab::Estimates);
        $group = $request->estimateGroup();

        abort_if(
            JiraTask::query()->estimateReport($query)->where('jira_tasks.estimate_points', '>', 0)->count() > (int) config('reports.estimates_export.sync_limit'),
            422,
            __('This export is too large to download directly.'),
        );

        $report = $buildEstimatesReport->handle($query, $group);

        return response()->streamDownload(
            function () use ($writeEstimatesCsv, $report): void {
                $output = fopen('php://output', 'w');

                throw_if($output === false, RuntimeException::class, 'Unable to open the output stream for the estimates export.');

                $writeEstimatesCsv->handle($report, $output);

                fclose($output);
            },
            self::estimatesFilename($group),
            [
                'Content-Type'  => 'text/csv; charset=UTF-8',
                'Cache-Control' => 'no-store, private',
            ],
        );
    }

    public function queueEstimatesExport(ReportsRequest $request): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user = $request->user();

        ExportEstimatesJob::dispatch($organization, $user, $this->resolveQuery($request, ReportTab::Estimates), $request->estimateGroup(), (string) Str::uuid());

        Inertia::flash('toast', ['type' => 'success', 'message' => __("We're preparing your export. You'll receive it by email at :email.", ['email' => $user->email])]);

        return back();
    }

    public function downloadEstimatesExport(Request $request, string $export): StreamedResponse | RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();
        $path         = ExportEstimatesJob::path($organization, $export);

        abort_unless($request->user()->can('viewReports', $organization), 403);

        if (!$request->hasValidSignature() || !Storage::exists($path)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('This export link has expired. Export again from the report.')]);

            return to_route('reports.index', ['organization' => $organization->slug, 'tab' => ReportTab::Estimates->value]);
        }

        abort_unless((string) $request->query('user') === (string) $request->user()?->getAuthIdentifier(), 403);

        $group = EstimateGroup::tryFrom($request->string('group')->toString()) ?? EstimateGroup::default();

        return Storage::download($path, self::estimatesFilename($group), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public static function estimatesFilename(EstimateGroup $group): string
    {
        return "estimates-vs-actuals-$group->value.csv";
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
        $query = $this->resolveQuery($request, $request->tab());

        return $downloadOverviewCsv->handle(
            $export,
            $buildOverviewReport->handle($query),
            $request->sortColumn(),
            $request->sortDirection(),
            "chronos-$export->value-{$query->window->startDate}-{$query->window->endDate}.csv",
        );
    }

    private function resolveQuery(ReportsRequest $request, ReportTab $tab): ReportQueryDTO
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $this->resolveReportQuery->handle($organization, $request, $tab);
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
    private function appsMeetingsProps(ReportQueryDTO $query, BuildAppsMeetingsReport $buildAppsMeetingsReport): array
    {
        if ($query->tab !== ReportTab::AppsMeetings) {
            return [];
        }

        return ['appsMeetings' => Inertia::defer(fn(): array => $buildAppsMeetingsReport->handle($query))];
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

    /** @return array<string, DeferProp> */
    private function paidTimeOffProps(ReportQueryDTO $query, BuildPaidTimeOffReport $buildPaidTimeOffReport): array
    {
        if ($query->tab !== ReportTab::PaidTimeOff || !$query->hasPeople()) {
            return [];
        }

        return ['paidTimeOff' => Inertia::defer(fn(): array => $buildPaidTimeOffReport->handle($query), 'paid-time-off')];
    }

    /**
     * Suspicious activity is security data, so its tab is only offered with view security events.
     *
     * @return array<int, ReportTab>
     */
    private function visibleTabs(User $user): array
    {
        if ($user->can('viewAny', SuspiciousActivityEvent::class)) {
            return ReportTab::cases();
        }

        return collect(ReportTab::cases())->reject(fn(ReportTab $tab): bool => $tab === ReportTab::SuspiciousActivity)->values()->all();
    }

    /** @return array<string, DeferProp> */
    private function suspiciousActivityProps(ReportQueryDTO $query, BuildSuspiciousActivityReport $buildSuspiciousActivityReport): array
    {
        if ($query->tab !== ReportTab::SuspiciousActivity || !$query->hasPeople()) {
            return [];
        }

        return [
            'suspiciousActivity' => Inertia::defer(fn() => $buildSuspiciousActivityReport->handle($query)->toArray(), 'suspicious-activity'),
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
