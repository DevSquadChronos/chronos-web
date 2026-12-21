<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Reports\BuildEstimatesReport;
use App\Actions\Reports\BuildMeetingTimeCsv;
use App\Actions\Reports\BuildMeetingTimeReport;
use App\Actions\Reports\BuildOverviewReport;
use App\Actions\Reports\BuildReportFilterOptions;
use App\Actions\Reports\BuildReportTabProps;
use App\Actions\Reports\DownloadOverviewCsv;
use App\Actions\Reports\ResolveReportQueryFromRequest;
use App\Actions\Reports\WriteEstimatesCsv;
use App\DTO\Reports\ReportQueryDTO;
use App\Enums\EstimateGroup;
use App\Enums\OverviewExport;
use App\Enums\ReportTab;
use App\Http\Requests\Reports\ReportsExportRequest;
use App\Http\Requests\Reports\ReportsRequest;
use App\Jobs\ExportEstimatesJob;
use App\Models\JiraTask;
use App\Models\Organization;
use App\Models\SuspiciousActivityEvent;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

readonly class ReportsController
{
    public function __construct(private ResolveReportQueryFromRequest $resolveReportQuery) {}

    public function index(
        ReportsRequest $request,
        BuildReportFilterOptions $buildReportFilterOptions,
        BuildReportTabProps $buildReportTabProps,
    ): Response {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user  = $request->user();
        $query = $this->resolveQuery($request, $request->tab());

        return Inertia::render('reports/index', [
            'period'            => $request->period(),
            'tab'               => $query->tab,
            'tabs'              => array_map(fn(ReportTab $tab): array => ['value' => $tab->value, 'label' => $tab->label()], $this->visibleTabs($user)),
            'window'            => $query->window->toArray(),
            'timezone'          => $query->window->timezone,
            'hasStoredTimezone' => !is_null($user->timezone),
            'scope'             => $query->scope,
            'filters'           => [
                'teams'    => $query->roleSlugs ?? [],
                'people'   => array_map(fn(int $id): string => (string) $id, $query->selectedPeopleIds),
                'projects' => array_map(fn(int $id): string => (string) $id, $query->projectIds ?? []),
            ],
            ...$buildReportFilterOptions->handle($organization, $query),
            'hasPeople'            => $query->hasPeople(),
            'estimateGroup'        => $request->estimateGroup(),
            'estimatesExportLimit' => (int) config('reports.estimates_export.sync_limit'),
            ...$buildReportTabProps->handle($organization, $user, $query, $request->estimateGroup()),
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
                $output = fopen('php://output', 'wb');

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
     * @return array<int, ReportTab>
     */
    private function visibleTabs(User $user): array
    {
        return collect(ReportTab::cases())
            ->reject(fn(ReportTab $tab): bool => $tab === ReportTab::SuspiciousActivity && !$user->can('viewAny', SuspiciousActivityEvent::class))
            ->values()
            ->all();
    }
}
