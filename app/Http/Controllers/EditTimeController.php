<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\TimeEntries\BuildEditTimeDay;
use App\Actions\TimeEntries\CountScreenshotsOutsideEntry;
use App\Actions\TimeEntries\CreateTimeEntry;
use App\Actions\TimeEntries\DeleteTimeEntry;
use App\Actions\TimeEntries\OverwriteOverlappingEntries;
use App\Actions\TimeEntries\ResolveVisibleMembers;
use App\Actions\TimeEntries\UpdateTimeEntry;
use App\Http\Requests\TimeEntries\DestroyRequest;
use App\Http\Requests\TimeEntries\ShowDayRequest;
use App\Http\Requests\TimeEntries\StoreRequest;
use App\Http\Requests\TimeEntries\UpdateDayRequest;
use App\Http\Requests\TimeEntries\UpdateRequest;
use App\Http\Requests\TimeEntries\UpdateTimezoneRequest;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectUser;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class EditTimeController
{
    public function index(ShowDayRequest $request, ResolveVisibleMembers $resolveVisibleMembers, BuildEditTimeDay $buildEditTimeDay): Response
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

        $day = $buildEditTimeDay->handle(
            $subject,
            $window,
            $request->has('page') ? Paginator::resolveCurrentPage() : null,
            $linked?->id,
        );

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
            'summary'            => $day['summary'],
            'entries'            => $day['entries'],
            'notWorking'         => $day['notWorking'],
            'carriedOver'        => $day['carriedOver'],
            'timeline'           => $day['timeline'],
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

    /**
     * @throws Throwable
     */
    public function store(StoreRequest $request, CreateTimeEntry $createTimeEntry, OverwriteOverlappingEntries $overwrite): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        DB::transaction(function () use ($request, $actor, $createTimeEntry, $overwrite): void {
            if ($request->overwrites()) {
                $overwrite->handle($request->subjectMember(), $actor, $request->startedAt(), $request->endedAt(), $request->string('reason')->toString());
            }

            $createTimeEntry->handle($request->subjectMember(), $actor, $this->entryAttributes($request));
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Time entry added.')]);

        return back();
    }

    /**
     * @throws Throwable
     */
    public function update(UpdateRequest $request, TimeEntry $timeEntry, UpdateTimeEntry $updateTimeEntry, OverwriteOverlappingEntries $overwrite, CountScreenshotsOutsideEntry $countScreenshotsOutsideEntry): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        DB::transaction(function () use ($request, $actor, $timeEntry, $updateTimeEntry, $overwrite): void {
            if ($request->overwrites()) {
                $overwrite->handle($request->subjectMember(), $actor, $request->startedAt(), $request->endedAt(), $request->string('reason')->toString(), $timeEntry);
            }

            $updateTimeEntry->handle($timeEntry, $actor, $this->entryAttributes($request));
        });

        $uncovered = $countScreenshotsOutsideEntry->handle($timeEntry);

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
     * The entry fields the store and update forms share.
     *
     * @return array{started_at: CarbonImmutable, ended_at: CarbonImmutable, project_id: int, task_id: int, new_task_title: string, reason: string}
     */
    private function entryAttributes(StoreRequest | UpdateRequest $request): array
    {
        return [
            'started_at'     => $request->startedAt(),
            'ended_at'       => $request->endedAt(),
            'project_id'     => $request->integer('project_id'),
            'task_id'        => $request->integer('task_id'),
            'new_task_title' => $request->string('new_task_title')->toString(),
            'reason'         => $request->string('reason')->toString(),
        ];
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
            ->whereIn('id', ProjectUser::query()->where('user_id', $member->id)->select('project_id'))
            ->when($allowedProjectIds !== null, fn(Builder $query): Builder => $query->whereIn('id', $allowedProjectIds ?? []))
            ->with([
                'tasks' => fn(HasMany $query): HasMany => $query
                    ->offered()
                    ->select(['id', 'project_id', 'title', 'jira_issue_key', 'is_from_jira'])
                    ->orderBy('title'),
            ])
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
}
