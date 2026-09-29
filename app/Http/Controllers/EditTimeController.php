<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\TimeEntries\CreateTimeEntry;
use App\Actions\TimeEntries\DeleteTimeEntry;
use App\Actions\TimeEntries\UpdateTimeEntry;
use App\Http\Requests\TimeEntries\DestroyRequest;
use App\Http\Requests\TimeEntries\ShowDayRequest;
use App\Http\Requests\TimeEntries\StoreRequest;
use App\Http\Requests\TimeEntries\UpdateDayRequest;
use App\Http\Requests\TimeEntries\UpdateRequest;
use App\Http\Requests\TimeEntries\UpdateTimezoneRequest;
use App\Http\Resources\TimeEntryRowResource;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Screenshot;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class EditTimeController
{
    private const int ENTRIES_PER_PAGE = 15;

    public function index(ShowDayRequest $request): Response
    {
        /** @var User $member */
        $member = $request->user();

        $date   = $request->viewedDate();
        $window = $request->window();

        $request->session()->put(ShowDayRequest::SESSION_KEY, $date);

        $linked = $request->linkedEntry();

        $day        = $this->day($member, $window);
        $page       = $this->pageToOpen($request, $day, $linked?->id);
        $entries    = $this->paginateEntries($member, $window, $page);
        $notWorking = $this->notWorkingRows($day, $this->dayOpensAt($member, $window), $window, $entries);

        return Inertia::render('time/edit', [
            'date'               => $date,
            'timezone'           => $request->timezone(),
            'highlightedEntryId' => $linked?->id,
            'summary'            => $this->summarize($day),
            'entries'            => $entries->through(fn(TimeEntry $entry): array => new TimeEntryRowResource($entry)->resolve()),
            'notWorking'         => $notWorking,
            'timeline'           => $this->timeline($day),
            'projects'           => $this->trackableProjects($member),
            'hasStoredTimezone'  => $member->timezone !== null,
        ]);
    }

    public function store(StoreRequest $request, CreateTimeEntry $createTimeEntry): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();

        $createTimeEntry->handle($member, [
            'started_at'     => $request->startedAt(),
            'ended_at'       => $request->endedAt(),
            'project_id'     => $request->integer('project_id'),
            'task_id'        => $request->integer('task_id'),
            'new_task_title' => $request->string('new_task_title')->toString(),
            'reason'         => $request->string('reason')->toString(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Time entry added.')]);

        return back();
    }

    public function update(UpdateRequest $request, TimeEntry $timeEntry, UpdateTimeEntry $updateTimeEntry): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();

        $updateTimeEntry->handle($timeEntry, $member, [
            'started_at'     => $request->startedAt(),
            'ended_at'       => $request->endedAt(),
            'project_id'     => $request->integer('project_id'),
            'task_id'        => $request->integer('task_id'),
            'new_task_title' => $request->string('new_task_title')->toString(),
            'reason'         => $request->string('reason')->toString(),
        ]);

        $uncovered = $this->screenshotsOutsideRange($timeEntry);

        Inertia::flash('toast', $uncovered === 0
            ? ['type' => 'success', 'message' => __('Time entry updated.')]
            : ['type' => 'warning', 'message' => __(':count screenshot(s) now fall outside this entry.', ['count' => $uncovered])]);

        return back();
    }

    public function destroy(DestroyRequest $request, TimeEntry $timeEntry, DeleteTimeEntry $deleteTimeEntry): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();

        $deleteTimeEntry->handle($timeEntry, $member, $request->string('reason')->toString());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Time entry removed.')]);

        return back();
    }

    public function updateTimezone(UpdateTimezoneRequest $request): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();

        $member->update(['timezone' => $request->string('timezone')->toString()]);

        return back();
    }

    public function updateDay(UpdateDayRequest $request): RedirectResponse
    {
        $request->session()->put(ShowDayRequest::SESSION_KEY, $request->string('date')->toString());

        /** @var Organization $organization */
        $organization = tenant();

        return to_route('time.edit', ['organization' => $organization->slug]);
    }

    /**
     * @return array<int, array{id: int, name: string, tasks: array<int, array{id: int, title: string}>}>
     */
    private function trackableProjects(User $member): array
    {
        /** @var Collection<int, Project> $projects */
        $projects = Project::query()
            ->select(['id', 'name'])
            ->whereNull('archived_at')
            ->whereIn('id', DB::table('project_user')->where('user_id', $member->id)->select('project_id'))
            ->with(['tasks' => fn($query) => $query->where('is_ad_hoc', false)->select(['id', 'project_id', 'title'])->orderBy('title')])
            ->orderBy('name')
            ->get();

        return $projects
            ->map(fn(Project $project): array => [
                'id'    => $project->id,
                'name'  => $project->name,
                'tasks' => $project->tasks
                    ->map(fn(Task $task): array => ['id' => $task->id, 'title' => $task->title])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    private function screenshotsOutsideRange(TimeEntry $entry): int
    {
        if ($entry->ended_at === null) {
            return 0;
        }

        return Screenshot::query()
            ->where('time_entry_id', $entry->id)
            ->where(function ($query) use ($entry): void {
                $query
                    ->where('captured_at', '<', $entry->started_at)
                    ->orWhere('captured_at', '>', $entry->ended_at);
            })
            ->count();
    }

    /**
     * @param  array{from: CarbonImmutable, to: CarbonImmutable} $window
     * @return Collection<int, TimeEntry>
     */
    private function day(User $member, array $window): Collection
    {
        return TimeEntry::query()
            ->forMemberDay($member->id, $window['from'], $window['to'])
            ->get(['id', 'started_at', 'ended_at', 'tracked_seconds', 'manually_adjusted_at']);
    }

    /**
     * @param  array{from: CarbonImmutable, to: CarbonImmutable} $window
     * @return LengthAwarePaginator<int, TimeEntry>
     */
    private function paginateEntries(User $member, array $window, int $page): LengthAwarePaginator
    {
        return TimeEntry::query()
            ->with(['project', 'task'])
            ->withLatestAdjustmentReason()
            ->forMemberDay($member->id, $window['from'], $window['to'])
            ->paginate(self::ENTRIES_PER_PAGE, ['*'], 'page', $page)
            ->withQueryString();
    }

    /**
     * @param Collection<int, TimeEntry> $day
     */
    private function pageToOpen(ShowDayRequest $request, Collection $day, ?int $entryId): int
    {
        $pages = max(1, (int) ceil($day->count() / self::ENTRIES_PER_PAGE));

        $asked = $request->has('page')
            ? Paginator::resolveCurrentPage()
            : $this->pageHolding($day, $entryId) ?? 1;

        return min(max(1, $asked), $pages);
    }

    /**
     * @param Collection<int, TimeEntry> $day
     */
    private function pageHolding(Collection $day, ?int $entryId): ?int
    {
        if ($entryId === null) {
            return null;
        }

        $position = $day->search(fn(TimeEntry $entry): bool => $entry->id === $entryId);

        return $position === false ? null : intdiv((int) $position, self::ENTRIES_PER_PAGE) + 1;
    }

    /**
     * @param  Collection<int, TimeEntry> $day
     * @return array{trackedSeconds: int, startedAt: ?string, finishedAt: ?string}
     */
    private function summarize(Collection $day): array
    {
        $closed = $day->filter(fn(TimeEntry $entry): bool => !$entry->isRunning());

        return [
            'trackedSeconds' => (int) $day->sum('tracked_seconds'),
            'startedAt'      => $day->min('started_at')?->toIso8601ZuluString('millisecond'),
            'finishedAt'     => $closed->max('ended_at')?->toIso8601ZuluString('millisecond'),
        ];
    }

    /**
     * @param  Collection<int, TimeEntry> $day
     * @return list<array{id: int, startedAt: string, endedAt: ?string, isManuallyAdjusted: bool}>
     */
    private function timeline(Collection $day): array
    {
        $bands = [];

        foreach ($day as $entry) {
            $bands[] = [
                'id'                 => $entry->id,
                'startedAt'          => $entry->started_at->toIso8601ZuluString('millisecond'),
                'endedAt'            => $entry->ended_at?->toIso8601ZuluString('millisecond'),
                'isManuallyAdjusted' => $entry->isManuallyAdjusted(),
            ];
        }

        return $bands;
    }

    /**
     * @param  array{from: CarbonImmutable, to: CarbonImmutable} $window
     */
    private function dayOpensAt(User $member, array $window): CarbonImmutable
    {
        $format = new TimeEntry()->getDateFormat();

        $carriedOver = TimeEntry::query()
            ->where('user_id', $member->id)
            ->where('started_at', '<', $window['from']->format($format))
            ->where('ended_at', '>', $window['from']->format($format))
            ->reorder()
            ->max('ended_at');

        return $carriedOver === null
            ? $window['from']
            : $window['from']->max(CarbonImmutable::parse($carriedOver, 'UTC'));
    }

    /**
     * @param  Collection<int, TimeEntry>          $day
     * @param  array{from: CarbonImmutable, to: CarbonImmutable} $window
     * @param  LengthAwarePaginator<int, TimeEntry> $entries
     * @return list<array{startedAt: string, endedAt: string, seconds: int}>
     */
    private function notWorkingRows(Collection $day, CarbonImmutable $opensAt, array $window, LengthAwarePaginator $entries): array
    {
        if ($day->isEmpty()) {
            return [];
        }

        $closesAt = $window['to']->min(CarbonImmutable::now());
        $cursor   = $opensAt;

        /** @var array<int, array{startedAt: string, endedAt: string, seconds: int}> $before */
        $before = [];

        foreach ($day as $entry) {
            if ($entry->started_at->greaterThan($cursor)) {
                $before[$entry->id] = $this->notWorkingRow($cursor, $entry->started_at);
            }

            $endedAt = $entry->ended_at ?? $closesAt;

            if ($endedAt->greaterThan($cursor)) {
                $cursor = CarbonImmutable::instance($endedAt);
            }
        }

        $rows = [];

        foreach ($entries->items() as $entry) {
            if (isset($before[$entry->id])) {
                $rows[] = $before[$entry->id];
            }
        }

        if ($entries->isNotEmpty() && $entries->currentPage() >= $entries->lastPage() && $closesAt->greaterThan($cursor)) {
            $rows[] = $this->notWorkingRow($cursor, $closesAt);
        }

        return $rows;
    }

    /**
     * @return array{startedAt: string, endedAt: string, seconds: int}
     */
    private function notWorkingRow(CarbonInterface $from, CarbonInterface $to): array
    {
        return [
            'startedAt' => $from->toIso8601ZuluString('millisecond'),
            'endedAt'   => $to->toIso8601ZuluString('millisecond'),
            'seconds'   => (int) $from->diffInSeconds($to),
        ];
    }
}
