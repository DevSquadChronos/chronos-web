<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Reports\BuildManualEditLogEntry;
use App\Actions\Reports\BuildManualTimeSummary;
use App\Actions\Reports\BuildReportFilterOptions;
use App\Actions\Reports\QueryManualEditLog;
use App\Actions\Reports\ResolveReportQuery;
use App\Actions\Reports\ResolveReportWindow;
use App\DTO\Reports\ManualEditLogEntryDTO;
use App\DTO\Reports\ReportQueryDTO;
use App\Enums\ReportTab;
use App\Http\Requests\Reports\ReportsRequest;
use App\Models\Organization;
use App\Models\TimeEntryAdjustment;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\Response;

class ReportsController
{
    private const int EDIT_LOG_PER_PAGE = 25;

    public function index(
        ReportsRequest $request,
        ResolveReportWindow $resolveReportWindow,
        ResolveReportQuery $resolveReportQuery,
        BuildReportFilterOptions $buildReportFilterOptions,
        BuildManualTimeSummary $buildManualTimeSummary,
        QueryManualEditLog $queryManualEditLog,
        BuildManualEditLogEntry $buildManualEditLogEntry,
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
            ...$this->manualTimeProps($query, $buildManualTimeSummary, $queryManualEditLog, $buildManualEditLogEntry),
        ]);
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
