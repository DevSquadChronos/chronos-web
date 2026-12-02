<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\TimeEntries\CreateTimeEntry;
use App\Actions\TimeEntries\DeleteTimeEntry;
use App\Actions\TimeEntries\OverwriteOverlappingEntries;
use App\Actions\TimeEntries\ResolveUnsyncedSeconds;
use App\Actions\TimeEntries\ResolveVisibleMembers;
use App\Actions\TimeEntries\UpdateTimeEntry;
use App\Builders\TimeEntriesBuilder;
use App\DTO\TimeEntries\TimeSubjectDTO;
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

    public function index(ShowDayRequest $request, ResolveVisibleMembers $resolveVisibleMembers, ResolveUnsyncedSeconds $resolveUnsyncedSeconds): Response
    {
        $subject = $request->subject();
        $member  = $subject->member;

        /** @var User $actor */
        $actor = $request->user();

        /** @var Organization $organization */
        $organization = tenant();

        $date   = $request->viewedDate();
        $window = $request->window();

        $request->session()->put(ShowDayRequest::SESSION_KEY, $date);
        $request->session()->put(ShowDayRequest::SESSION_MEMBER_KEY, $member->id);

        $linked = $request->linkedEntry();

        $day        = $this->day($member, $window, $subject);
        $page       = $this->pageToOpen($request, $day, $linked?->id);
        $entries    = $this->paginateEntries($member, $window, $page, $subject);
        $notWorking = $this->notWorkingRows($day, $this->dayOpensAt($member, $window, $subject), $window, $entries);
        $unsynced   = $resolveUnsyncedSeconds->handle($day);
        $carried    = $this->carriedEntry($member, $window, $subject);
        $ptoSeconds = $this->ptoSecondsWithin($day, $carried, $window);

        if ($subject->fellBack) {
            Inertia::flash('toast', [
                'type'    => 'warning',
                'message' => __('That team member is no longer available to you. Showing your own day instead.'),
            ]);
        }

        return Inertia::render('time/edit', [
            'date'               => $date,
            'timezone'           => $request->timezone(),
            'highlightedEntryId' => $linked?->id,
            'summary'            => $this->summarize($day, $unsynced, $ptoSeconds),
            'entries'            => $this->entryRows($entries, $unsynced),
            'notWorking'         => $notWorking,
            'carriedOver'        => $this->carriedOver($member, $carried),
            'timeline'           => $this->timeline($day),
            'projects'           => $this->trackableProjects($member, $subject->projectIds),
            'hasStoredTimezone'  => $actor->timezone !== null,
            'members'            => $this->memberOptions($resolveVisibleMembers, $organization, $actor),
            'selectedMemberId'   => $member->id,
            'viewerId'           => $actor->id,
            'viewingSelf'        => $subject->isSelf,
            'canEdit'            => $subject->canWrite,
            'readOnlyReason'     => $subject->canWrite
                ? null
                : __('This member has been deactivated. Their time can only be reviewed.'),
        ]);
    }

    public function store(StoreRequest $request, CreateTimeEntry $createTimeEntry, OverwriteOverlappingEntries $overwrite): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        DB::transaction(function () use ($request, $actor, $createTimeEntry, $overwrite): void {
            if ($request->overwrites()) {
                $overwrite->handle($request->subjectMember(), $actor, $request->startedAt(), $request->endedAt(), $request->string('reason')->toString());
            }

            $createTimeEntry->handle($request->subjectMember(), $actor, [
                'started_at'     => $request->startedAt(),
                'ended_at'       => $request->endedAt(),
                'project_id'     => $request->integer('project_id'),
                'task_id'        => $request->integer('task_id'),
                'new_task_title' => $request->string('new_task_title')->toString(),
                'reason'         => $request->string('reason')->toString(),
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Time entry added.')]);

        return back();
    }

    public function update(UpdateRequest $request, TimeEntry $timeEntry, UpdateTimeEntry $updateTimeEntry, OverwriteOverlappingEntries $overwrite): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        DB::transaction(function () use ($request, $actor, $timeEntry, $updateTimeEntry, $overwrite): void {
            if ($request->overwrites()) {
                $overwrite->handle($request->subjectMember(), $actor, $request->startedAt(), $request->endedAt(), $request->string('reason')->toString(), $timeEntry);
            }

            $updateTimeEntry->handle($timeEntry, $actor, [
                'started_at'     => $request->startedAt(),
                'ended_at'       => $request->endedAt(),
                'project_id'     => $request->integer('project_id'),
                'task_id'        => $request->integer('task_id'),
                'new_task_title' => $request->string('new_task_title')->toString(),
                'reason'         => $request->string('reason')->toString(),
            ]);
        });

        $uncovered = $this->screenshotsOutsideRange($timeEntry);

        Inertia::flash('toast', $uncovered === 0
            ? ['type' => 'success', 'message' => __('Time entry updated.')]
            : ['type' => 'warning', 'message' => __(':count screenshot(s) now fall outside this entry.', ['count' => $uncovered])]);

        return back();
    }

    public function destroy(DestroyRequest $request, TimeEntry $timeEntry, DeleteTimeEntry $deleteTimeEntry): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $deleteTimeEntry->handle($timeEntry, $actor, $request->string('reason')->toString());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Time entry removed.')]);

        return back();
    }

    public function updateTimezone(UpdateTimezoneRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $actor->update(['timezone' => $request->string('timezone')->toString()]);

        return back();
    }

    public function updateDay(UpdateDayRequest $request): RedirectResponse
    {
        $request->session()->put(ShowDayRequest::SESSION_KEY, $request->string('date')->toString());
        $request->session()->put(ShowDayRequest::SESSION_MEMBER_KEY, $request->subjectMember()->id);

        /** @var Organization $organization */
        $organization = tenant();

        return to_route('time.edit', ['organization' => $organization->slug]);
    }

    /**
     * @param  LengthAwarePaginator<int, TimeEntry> $entries
     * @param  array<int, int>                      $unsynced
     * @return LengthAwarePaginator<int, array<mixed>>
     */
    private function entryRows(LengthAwarePaginator $entries, array $unsynced): LengthAwarePaginator
    {
        $actorIds = $entries
            ->getCollection()
            ->map(fn(TimeEntry $entry): array => [
                'actor' => $entry->getAttribute('latest_adjustment_user_id'),
                'owner' => $entry->user_id,
            ])
            ->filter(fn(array $pair): bool => $pair['actor'] !== null && (int) $pair['actor'] !== $pair['owner'])
            ->pluck('actor')
            ->unique()
            ->values();

        $names = $actorIds->isEmpty()
            ? collect()
            : User::query()->whereIn('id', $actorIds->all())->pluck('name', 'id');

        $entries->getCollection()->each(function (TimeEntry $entry) use ($names, $unsynced): void {
            $entry->setAttribute('unsynced_seconds', $unsynced[$entry->id] ?? 0);

            $actorId = $entry->getAttribute('latest_adjustment_user_id');

            $entry->setAttribute(
                'changed_by',
                $actorId === null || (int) $actorId === $entry->user_id || !$names->has($actorId)
                    ? null
                    : ['id' => (int) $actorId, 'name' => $names->get($actorId)]
            );
        });

        return $entries->through(fn(TimeEntry $entry): array => new TimeEntryRowResource($entry)->resolve());
    }

    /**
     * @return ?array{
     *     active: array<int, array{id: int, name: string, avatar: ?string, isDeactivated: bool}>,
     *     deactivated: array<int, array{id: int, name: string, avatar: ?string, isDeactivated: bool}>,
     * }
     */
    private function memberOptions(ResolveVisibleMembers $resolveVisibleMembers, Organization $organization, User $actor): ?array
    {
        $visible = $resolveVisibleMembers->handle($organization, $actor);

        if (!$visible instanceof Collection) {
            return null;
        }

        $toOption = fn(User $member): array => [
            'id'            => $member->id,
            'name'          => $member->name,
            'avatar'        => $member->avatar,
            'isDeactivated' => $member->pivot->deactivated_at !== null,
        ];

        return [
            'active' => $visible
                ->filter(fn(User $member): bool => $member->pivot->deactivated_at === null)
                ->map($toOption)
                ->values()
                ->all(),
            'deactivated' => $visible
                ->filter(fn(User $member): bool => $member->pivot->deactivated_at !== null)
                ->map($toOption)
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  ?array<int, int> $allowedProjectIds
     * @return array<int, array{id: int, name: string, tasks: array<int, array{id: int, title: string, jiraKey: ?string}>}>
     */
    private function trackableProjects(User $member, ?array $allowedProjectIds = null): array
    {
        /** @var Collection<int, Project> $projects */
        $projects = Project::query()
            ->select(['id', 'name'])
            ->whereNull('archived_at')
            ->whereIn('id', DB::table('project_user')->where('organization_id', tenant()?->getTenantKey())->where('user_id', $member->id)->select('project_id'))
            ->when($allowedProjectIds !== null, fn($query) => $query->whereIn('id', $allowedProjectIds ?? []))
            ->with(['tasks' => fn($query) => $query->offered()->select(['id', 'project_id', 'title', 'jira_issue_key', 'is_from_jira'])->orderBy('title')])
            ->orderBy('name')
            ->get();

        return $projects
            ->map(fn(Project $project): array => [
                'id'    => $project->id,
                'name'  => $project->name,
                'tasks' => $project->tasks
                    ->map(fn(Task $task): array => ['id' => $task->id, 'title' => $task->title, 'jiraKey' => $task->jiraKey()])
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

    private function visibleTo(TimeEntriesBuilder $query, TimeSubjectDTO $subject): TimeEntriesBuilder
    {
        return $query->when(
            $subject->restrictsProjects(),
            fn(TimeEntriesBuilder $query) => $query->whereIn('project_id', $subject->projectIds ?? [])
        );
    }

    /**
     * @param  array{from: CarbonImmutable, to: CarbonImmutable} $window
     * @return Collection<int, TimeEntry>
     */
    private function day(User $member, array $window, TimeSubjectDTO $subject): Collection
    {
        return $this->visibleTo(
            TimeEntry::query()->forMemberDay($member->id, $window['from'], $window['to'])->with('project:id,name'),
            $subject,
        )->get(['id', 'project_id', 'started_at', 'ended_at', 'tracked_seconds', 'manually_adjusted_at', 'source']);
    }

    /**
     * @param  array{from: CarbonImmutable, to: CarbonImmutable} $window
     * @return LengthAwarePaginator<int, TimeEntry>
     */
    private function paginateEntries(User $member, array $window, int $page, TimeSubjectDTO $subject): LengthAwarePaginator
    {
        return $this->visibleTo(
            TimeEntry::query()
                ->with(['project', 'task'])
                ->withLatestAdjustment()
                ->forMemberDay($member->id, $window['from'], $window['to']),
            $subject,
        )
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
     * @param  array<int, int>            $unsynced
     * @param  int                        $ptoSeconds seconds of PTO that fall inside the viewed day
     * @return array{trackedSeconds: int, startedAt: ?string, finishedAt: ?string}
     */
    private function summarize(Collection $day, array $unsynced, int $ptoSeconds): array
    {
        $worked = $day->reject(fn(TimeEntry $entry): bool => $entry->isPto());
        $closed = $worked->filter(fn(TimeEntry $entry): bool => !$entry->isRunning());

        return [
            'trackedSeconds' => (int) $worked->sum('tracked_seconds') + array_sum($unsynced) + $ptoSeconds,
            'startedAt'      => $worked->min('started_at')?->toIso8601ZuluString('millisecond'),
            'finishedAt'     => $closed->max('ended_at')?->toIso8601ZuluString('millisecond'),
        ];
    }

    /**
     * Seconds of PTO inside the viewed day: a PTO entry that starts before midnight, or runs past it,
     * only counts for the part that falls inside this day.
     *
     * @param  Collection<int, TimeEntry>                        $day
     * @param  array{from: CarbonImmutable, to: CarbonImmutable} $window
     */
    private function ptoSecondsWithin(Collection $day, ?TimeEntry $carried, array $window): int
    {
        $pto = $day->filter(fn(TimeEntry $entry): bool => $entry->isPto());

        if ($carried instanceof TimeEntry && $carried->isPto()) {
            $pto->push($carried);
        }

        return $pto->sum(function (TimeEntry $entry) use ($window): int {
            if ($entry->ended_at === null) {
                return 0;
            }

            $start = $entry->started_at->max($window['from']);
            $end   = $entry->ended_at->min($window['to']);

            return $end->greaterThan($start) ? (int) $start->diffInSeconds($end) : 0;
        });
    }

    /**
     * @param  Collection<int, TimeEntry> $day
     * @return list<array{id: int, startedAt: string, endedAt: ?string, isManuallyAdjusted: bool, isPto: bool, label: string}>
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
                'isPto'              => $entry->isPto(),
                'label'              => $entry->project->name ?? __('PTO'),
            ];
        }

        return $bands;
    }

    /**
     * @param array{from: CarbonImmutable, to: CarbonImmutable} $window
     */
    private function carriedEntry(User $member, array $window, TimeSubjectDTO $subject): ?TimeEntry
    {
        $entry = $this->visibleTo(
            TimeEntry::query()
                ->carriedInto($member->id, $window['from'], $window['to'])
                ->with('project:id,name'),
            $subject,
        )->first(['id', 'project_id', 'started_at', 'ended_at', 'source']);

        return $entry?->ended_at === null ? null : $entry;
    }

    /**
     * @return ?array{id: int, startedAt: string, endedAt: string, label: string, isPto: bool, previousDate: string}
     */
    private function carriedOver(User $member, ?TimeEntry $entry): ?array
    {
        if (!$entry instanceof TimeEntry || $entry->ended_at === null) {
            return null;
        }

        return [
            'id'           => $entry->id,
            'startedAt'    => $entry->started_at->toIso8601ZuluString('millisecond'),
            'endedAt'      => $entry->ended_at->toIso8601ZuluString('millisecond'),
            'label'        => $entry->project->name ?? __('PTO'),
            'isPto'        => $entry->isPto(),
            'previousDate' => $entry->started_at->setTimezone($member->resolvedTimezone())->toDateString(),
        ];
    }

    /**
     * @param  array{from: CarbonImmutable, to: CarbonImmutable} $window
     */
    private function dayOpensAt(User $member, array $window, TimeSubjectDTO $subject): CarbonImmutable
    {
        $format = new TimeEntry()->getDateFormat();

        $carriedOver = $this->visibleTo(
            TimeEntry::query()
                ->where('user_id', $member->id)
                ->where('started_at', '<', $window['from']->format($format))
                ->where('ended_at', '>', $window['from']->format($format)),
            $subject,
        )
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

        if ($entries->currentPage() >= $entries->lastPage() && $closesAt->greaterThan($cursor)) {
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
