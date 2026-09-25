<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\TimeEntries\CreateTimeEntry;
use App\Actions\TimeEntries\DeleteTimeEntry;
use App\Actions\TimeEntries\ResolveTimeSubject;
use App\Actions\TimeEntries\UpdateTimeEntry;
use App\Builders\TimeEntriesBuilder;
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
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class EditTimeController
{
    private const int MAX_ENTRIES = 500;

    public function index(ShowDayRequest $request, ResolveTimeSubject $resolveTimeSubject): Response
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

        /** @var Collection<int, TimeEntry> $entries */
        $entries = TimeEntry::query()
            ->with(['project', 'task'])
            ->withLatestAdjustment()
            ->forMemberDay($member->id, $window['from'], $window['to'])
            ->when(
                $subject->restrictsProjects(),
                fn(TimeEntriesBuilder $query) => $query->whereIn('project_id', $subject->projectIds ?? [])
            )
            ->limit(self::MAX_ENTRIES)
            ->get();

        if ($subject->fellBack) {
            Inertia::flash('toast', [
                'type'    => 'warning',
                'message' => __('That team member is no longer available to you. Showing your own day instead.'),
            ]);
        }

        return Inertia::render('time/edit', [
            'date'               => $date,
            'timezone'           => $request->timezone(),
            'highlightedEntryId' => $this->highlightedEntryId($request, $entries),
            'summary'            => $this->summarize($entries),
            'entries'            => $this->entryRows($entries),
            'projects'           => $this->trackableProjects($member, $subject->projectIds),
            'hasStoredTimezone'  => $actor->timezone !== null,
            'members'            => $this->memberOptions($resolveTimeSubject, $organization, $actor),
            'selectedMemberId'   => $member->id,
            'viewerId'           => $actor->id,
            'viewingSelf'        => $subject->isSelf,
            'canEdit'            => $subject->canWrite,
            'readOnlyReason'     => $subject->canWrite
                ? null
                : __('This member has been deactivated. Their time can only be reviewed.'),
        ]);
    }

    public function store(StoreRequest $request, CreateTimeEntry $createTimeEntry): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $createTimeEntry->handle($request->subjectMember(), $actor, [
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
        $this->abortOnStaleVersion($timeEntry, $request->string('version')->toString());

        /** @var User $actor */
        $actor = $request->user();

        $updateTimeEntry->handle($timeEntry, $actor, [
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
        $this->abortOnStaleVersion($timeEntry, $request->string('version')->toString());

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

        return back();
    }

    private function abortOnStaleVersion(TimeEntry $entry, string $version): void
    {
        abort_unless(
            $entry->updated_at?->toIso8601ZuluString('millisecond') === $version,
            409,
            __('This entry changed somewhere else. Reload the day and try again.'),
        );
    }

    /**
     * @param  Collection<int, TimeEntry> $entries
     * @return array<int, array<string, mixed>>
     */
    private function entryRows(Collection $entries): array
    {
        $actorIds = $entries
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

        $entries->each(function (TimeEntry $entry) use ($names): void {
            $actorId = $entry->getAttribute('latest_adjustment_user_id');

            $entry->setAttribute(
                'changed_by',
                $actorId === null || (int) $actorId === $entry->user_id || !$names->has($actorId)
                    ? null
                    : ['id' => (int) $actorId, 'name' => $names->get($actorId)]
            );
        });

        return TimeEntryRowResource::collection($entries)->resolve();
    }

    /**
     * @return ?array{
     *     active: array<int, array{id: int, name: string, avatar: ?string, isDeactivated: bool}>,
     *     deactivated: array<int, array{id: int, name: string, avatar: ?string, isDeactivated: bool}>,
     * }
     */
    private function memberOptions(ResolveTimeSubject $resolveTimeSubject, Organization $organization, User $actor): ?array
    {
        $visible = $resolveTimeSubject->visibleMembers($organization, $actor);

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
     * @return array<int, array{id: int, name: string, tasks: array<int, array{id: int, title: string}>}>
     */
    private function trackableProjects(User $member, ?array $allowedProjectIds = null): array
    {
        /** @var Collection<int, Project> $projects */
        $projects = Project::query()
            ->select(['id', 'name'])
            ->whereNull('archived_at')
            ->whereIn('id', DB::table('project_user')->where('user_id', $member->id)->select('project_id'))
            ->when($allowedProjectIds !== null, fn($query) => $query->whereIn('id', $allowedProjectIds ?? []))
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
     * @param  Collection<int, TimeEntry> $entries
     */
    private function highlightedEntryId(ShowDayRequest $request, Collection $entries): ?int
    {
        $requested = $request->highlightedEntryId();

        if ($requested === null) {
            return null;
        }

        return $entries->contains('id', $requested) ? $requested : null;
    }

    /**
     * @param  Collection<int, TimeEntry> $entries
     * @return array{trackedSeconds: int, startedAt: ?string, finishedAt: ?string}
     */
    private function summarize(Collection $entries): array
    {
        $closed = $entries->filter(fn(TimeEntry $entry): bool => !$entry->isRunning());

        return [
            'trackedSeconds' => (int) $entries->sum('tracked_seconds'),
            'startedAt'      => $entries->min('started_at')?->toIso8601ZuluString('millisecond'),
            'finishedAt'     => $closed->max('ended_at')?->toIso8601ZuluString('millisecond'),
        ];
    }
}
