<?php

declare(strict_types = 1);

namespace App\Builders;

use App\Models\JiraTask;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskPin;
use App\Models\TimeEntry;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * @extends Builder<Task>
 */
class TasksBuilder extends Builder
{
    private const int CALENDAR_EVENT_TASK_LISTING_DAYS = 45;

    public function inProjectsForMember(int $userId): self
    {
        return $this
            ->join('projects', 'projects.id', '=', 'tasks.project_id')
            ->where('tasks.is_ad_hoc', false)
            ->where(fn(self $query) => $query
                ->where(fn(self $query) => $query
                    ->whereNull('tasks.calendar_event_id')
                    ->whereExists(fn(QueryBuilder $subQuery) => $subQuery
                        ->selectRaw('1')
                        ->from('project_user')
                        ->whereColumn('project_user.project_id', 'projects.id')
                        ->where('project_user.user_id', $userId)))
                ->orWhere(fn(self $query) => $query
                    ->whereNotNull('tasks.calendar_event_id')
                    ->where('tasks.user_id', $userId)));
    }

    public function inLiveProjectsForMember(int $userId): self
    {
        return $this
            ->inProjectsForMember($userId)
            ->offered()
            ->whereNull('projects.archived_at')
            ->where(fn(self $query) => $query
                ->whereNull('tasks.calendar_event_id')
                ->orWhere('tasks.created_at', '>=', now()->subDays(self::CALENDAR_EVENT_TASK_LISTING_DAYS)))
            ->orderBy('projects.name')
            ->orderBy('tasks.title')
            ->selectForListing();
    }

    public function selectForListing(): self
    {
        return $this->select([
            'tasks.id',
            'tasks.title',
            'tasks.jira_issue_key',
            'tasks.is_from_jira',
            'tasks.project_id',
            'tasks.requested_by_user_id',
            'tasks.calendar_event_id',
            'projects.name as project_name',
        ]);
    }

    public function offered(): self
    {
        return $this
            ->where('tasks.is_ad_hoc', false)
            ->where(function (self $query): void {
                $query->where('tasks.is_from_jira', false)->orWhereIn('tasks.jira_task_id', JiraTask::query()->whereNull('completed_at')->where('is_epic', false)->select('id'));
            });
    }

    /**
     * An epic is a container, never a task time is tracked on. Unlike offered(), a task completed in Jira still passes.
     */
    public function excludingEpics(): self
    {
        return $this->whereNotIn('tasks.id', Task::query()
            ->join('jira_tasks', 'jira_tasks.id', '=', 'tasks.jira_task_id')
            ->where('jira_tasks.is_epic', true)
            ->select('tasks.id'));
    }

    public function withTrackedSecondsForMember(int $userId, CarbonInterface $from, CarbonInterface $to): self
    {
        return $this->addSelect([
            'tracked_seconds_today' => TimeEntry::query()
                ->selectRaw('coalesce(sum(time_entries.tracked_seconds), 0)')
                ->whereColumn('time_entries.task_id', 'tasks.id')
                ->where('time_entries.user_id', $userId)
                ->startedBetween($from, $to),
        ]);
    }

    /**
     * The member's own tracked seconds on each task, across every day.
     */
    public function withAllTimeTrackedSecondsForMember(int $userId): self
    {
        return $this->addSelect([
            'tracked_seconds_all_time' => TimeEntry::query()
                ->selectRaw('coalesce(sum(time_entries.tracked_seconds), 0)')
                ->whereColumn('time_entries.task_id', 'tasks.id')
                ->where('time_entries.user_id', $userId),
        ]);
    }

    /**
     * Loads the member's own timebox on each task. A colleague's is never loaded.
     */
    public function withTimeboxForMember(int $userId): self
    {
        return $this->with(['timeboxes' => fn(Relation $query) => $query->where('user_id', $userId)]);
    }

    /**
     * The seconds every member tracked on each task, across every day.
     */
    public function withTrackedSeconds(): self
    {
        return $this->addSelect([
            'tracked_seconds' => TimeEntry::query()
                ->selectRaw('coalesce(sum(time_entries.tracked_seconds), 0)')
                ->whereColumn('time_entries.task_id', 'tasks.id'),
        ]);
    }

    public function withPinnedForMemberOn(int $userId, string $date): self
    {
        return $this->addSelect([
            'pinned_today' => TaskPin::query()
                ->selectRaw('1')
                ->whereColumn('task_pins.task_id', 'tasks.id')
                ->where('task_pins.user_id', $userId)
                ->whereDate('task_pins.pinned_on', $date)
                ->limit(1),
        ]);
    }

    public function forProjectTasksListing(Project $project): self
    {
        return $this
            ->forProject($project)
            ->offered()
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /**
     * The Project page's manual tasks: Jira tasks are listed from their own section.
     */
    public function manualForProjectListing(Project $project): self
    {
        return $this
            ->forProject($project)
            ->where('tasks.is_ad_hoc', false)
            ->where('tasks.is_from_jira', false)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->withTrackedSeconds();
    }
}
