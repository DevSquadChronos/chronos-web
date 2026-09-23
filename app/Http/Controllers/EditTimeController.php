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

    public function index(ShowDayRequest $request): Response
    {
        /** @var User $member */
        $member = $request->user();

        $date   = $request->viewedDate();
        $window = $request->window();

        $request->session()->put(ShowDayRequest::SESSION_KEY, $date);

        /** @var Collection<int, TimeEntry> $entries */
        $entries = TimeEntry::query()
            ->with(['project', 'task'])
            ->withLatestAdjustmentReason()
            ->forMemberDay($member->id, $window['from'], $window['to'])
            ->limit(self::MAX_ENTRIES)
            ->get();

        return Inertia::render('time/edit', [
            'date'               => $date,
            'timezone'           => $request->timezone(),
            'highlightedEntryId' => $this->highlightedEntryId($request, $entries),
            'summary'            => $this->summarize($entries),
            'entries'            => TimeEntryRowResource::collection($entries)->resolve(),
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
        $this->abortOnStaleVersion($timeEntry, $request->string('version')->toString());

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
        $this->abortOnStaleVersion($timeEntry, $request->string('version')->toString());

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
