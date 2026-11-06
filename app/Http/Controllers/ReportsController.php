<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Reports\BuildEstimatesReport;
use App\Actions\Reports\BuildReportFilterOptions;
use App\Actions\Reports\ResolveReportQuery;
use App\Actions\Reports\ResolveReportWindow;
use App\Actions\Reports\WriteEstimatesCsv;
use App\DTO\Reports\ReportQueryDTO;
use App\Enums\EstimateGroup;
use App\Enums\ReportTab;
use App\Http\Requests\Reports\ReportsRequest;
use App\Jobs\ExportEstimatesJob;
use App\Models\JiraTask;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsController
{
    public function __construct(
        private readonly ResolveReportWindow $resolveReportWindow,
        private readonly ResolveReportQuery $resolveReportQuery,
    ) {}

    public function index(ReportsRequest $request, BuildReportFilterOptions $buildReportFilterOptions, BuildEstimatesReport $buildEstimatesReport): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user  = $request->user();
        $query = $this->resolveQuery($request, $request->tab());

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
            'hasPeople'            => $query->hasPeople(),
            'estimateGroup'        => $request->estimateGroup(),
            'estimatesExportLimit' => (int) config('reports.estimates_export.sync_limit'),
            'estimates'            => $query->tab === ReportTab::Estimates
                ? fn() => $buildEstimatesReport->handle($query, $request->estimateGroup())
                : null,
        ]);
    }

    public function exportEstimates(ReportsRequest $request, BuildEstimatesReport $buildEstimatesReport, WriteEstimatesCsv $writeEstimatesCsv): StreamedResponse
    {
        $query = $this->resolveQuery($request, ReportTab::Estimates);
        $group = $request->estimateGroup();

        abort_if(
            JiraTask::query()->estimateReport($query)->where('jira_tasks.estimate_points', '>', 0)->count() > (int) config('reports.estimates_export.sync_limit'),
            422,
            'This export is too large to download directly.',
        );

        $report = $buildEstimatesReport->handle($query, $group);

        return response()->streamDownload(
            function () use ($writeEstimatesCsv, $report): void {
                $output = fopen('php://output', 'w');

                if ($output === false) {
                    throw new RuntimeException('Unable to open the output stream for the estimates export.');
                }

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
        return "estimates-vs-actuals-{$group->value}.csv";
    }

    private function resolveQuery(ReportsRequest $request, ReportTab $tab): ReportQueryDTO
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user = $request->user();

        return $this->resolveReportQuery->handle(
            $organization,
            $user,
            $this->resolveReportWindow->handle($request->period(), $request->timezone(), $request->rangeStart(), $request->rangeEnd()),
            $tab,
            $request->teamSlugs(),
            $request->personIds(),
            $request->projectIds(),
        );
    }
}
