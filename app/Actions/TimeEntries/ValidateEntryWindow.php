<?php

declare(strict_types = 1);

namespace App\Actions\TimeEntries;

use App\DTO\TimeEntries\TimeSubjectDTO;
use App\Models\Project;
use App\Models\ProjectUser;
use App\Models\Task;
use App\Models\TimeEntry;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Eloquent\Builder;

/**
 * The rules every added or edited entry follows, on Edit Time and through MCP:
 * it ends after it starts and not in the future, stays inside the day being
 * edited, overlaps nothing it may not overwrite, and goes to a live project the
 * member is on with a task that project offers.
 */
class ValidateEntryWindow
{
    /**
     * @param array{
     *     started_at: CarbonImmutable,
     *     ended_at: CarbonImmutable,
     *     day: array{from: CarbonImmutable, to: CarbonImmutable},
     *     project_id: int,
     *     task_id: int,
     *     overwrite: bool
     * } $entry
     *
     * @return array<string, string> one message per field that failed; an overlap names the other entry's project only when $nameProjects
     */
    public function handle(TimeSubjectDTO $subject, array $entry, ?TimeEntry $editing = null, bool $nameProjects = true): array
    {
        return [
            ...$this->rangeErrors($subject, $entry, $editing, $nameProjects),
            ...$this->projectAndTaskErrors($subject, $entry, $editing),
        ];
    }

    /**
     * @param array{started_at: CarbonImmutable, ended_at: CarbonImmutable, day: array{from: CarbonImmutable, to: CarbonImmutable}, project_id: int, task_id: int, overwrite: bool} $entry
     *
     * @return array<string, string>
     */
    private function rangeErrors(TimeSubjectDTO $subject, array $entry, ?TimeEntry $ignoring, bool $nameProjects): array
    {
        $startedAt = $entry['started_at'];
        $endedAt   = $entry['ended_at'];

        $windowErrors = match (true) {
            $endedAt->lessThanOrEqualTo($startedAt)                                                   => ['ended_at' => __('The end time must be after the start time.')],
            $endedAt->isFuture()                                                                      => ['ended_at' => __('An entry cannot end in the future.')],
            $startedAt->lessThan($entry['day']['from']) || $endedAt->greaterThan($entry['day']['to']) => ['ended_at' => __('An entry must stay inside the day being edited. Split it instead.')],
            default                                                                                   => null,
        };

        if (!is_null($windowErrors)) {
            return $windowErrors;
        }

        $conflict = $this->overlappingEntry($subject, $startedAt, $endedAt, $entry['overwrite'], $ignoring);

        return $conflict instanceof TimeEntry ? ['started_at' => $this->overlapMessage($subject, $conflict, $nameProjects)] : [];
    }

    /**
     * An entry being edited may keep the one-off task it already has, even though one-off tasks are never offered.
     *
     * @param array{started_at: CarbonImmutable, ended_at: CarbonImmutable, day: array{from: CarbonImmutable, to: CarbonImmutable}, project_id: int, task_id: int, overwrite: bool} $entry
     *
     * @return array<string, string>
     */
    private function projectAndTaskErrors(TimeSubjectDTO $subject, array $entry, ?TimeEntry $editing): array
    {
        $projectId = $entry['project_id'];
        $taskId    = $entry['task_id'];

        if ($editing instanceof TimeEntry && $this->keepsOwnCalendarEventTask($editing, $projectId, $taskId)) {
            return [];
        }

        if (!$this->belongsToMember($subject, $projectId)) {
            return ['project_id' => $subject->isSelf
                ? __('Pick a project you are assigned to.')
                : __('Pick a project this member is assigned to.')];
        }

        return $this->taskErrors($projectId, $taskId, $editing);
    }

    /** An active project the member is assigned to and, for someone else's time, one the actor may see. */
    private function belongsToMember(TimeSubjectDTO $subject, int $projectId): bool
    {
        $allowedProjectIds = $subject->projectIds;

        return Project::query()
            ->whereKey($projectId)
            ->whereNull('archived_at')
            ->whereIn('id', ProjectUser::query()->where('user_id', $subject->member->id)->select('project_id'))
            ->when($allowedProjectIds !== null, fn(Builder $query) => $query->whereIn('id', $allowedProjectIds ?? []))
            ->exists();
    }

    /**
     * No task, or the task the edited entry already has, needs no check; any other must be offered in the project.
     *
     * @return array<string, string>
     */
    private function taskErrors(int $projectId, int $taskId, ?TimeEntry $editing): array
    {
        $keepsTask = $taskId === 0
            || ($editing instanceof TimeEntry && $editing->task_id === $taskId && $editing->project_id === $projectId);

        $isValid = $keepsTask || Task::query()
            ->whereKey($taskId)
            ->where('project_id', $projectId)
            ->offered()
            ->exists();

        return $isValid ? [] : ['task_id' => __('Pick a task that belongs to the selected project.')];
    }

    private function keepsOwnCalendarEventTask(TimeEntry $editing, int $projectId, int $taskId): bool
    {
        return $editing->project_id === $projectId
            && $editing->task_id === $taskId
            && Task::query()->whereKey($editing->task_id)->whereNotNull('calendar_event_id')->exists();
    }

    private function overlappingEntry(
        TimeSubjectDTO $subject,
        CarbonImmutable $startedAt,
        CarbonImmutable $endedAt,
        bool $overwrite,
        ?TimeEntry $ignoring,
    ): ?TimeEntry {
        $allowedProjectIds = $subject->projectIds;

        return TimeEntry::query()
            ->where('user_id', $subject->member->id)
            ->when($ignoring instanceof TimeEntry, fn(Builder $query) => $query->whereKeyNot($ignoring->id))
            ->withoutPto()
            ->overlapping($startedAt, $endedAt)
            ->when($overwrite, fn(Builder $query) => $query->where(function (Builder $query) use ($allowedProjectIds): void {
                $query
                    ->whereNull('ended_at')
                    ->when($allowedProjectIds !== null, fn(Builder $query) => $query->orWhereNotIn('project_id', $allowedProjectIds ?? []));
            }))
            ->with('project:id,name')
            ->orderBy('started_at')
            ->first();
    }

    private function overlapMessage(TimeSubjectDTO $subject, TimeEntry $conflict, bool $nameProjects): string
    {
        $timezone = $subject->member->resolvedTimezone();

        $replace = [
            'start' => $conflict->started_at->copy()->setTimezone($timezone)->format('g:i A'),
            'end'   => $conflict->ended_at?->copy()->setTimezone($timezone)->format('g:i A') ?? __('now'),
        ];

        $allowedProjectIds = $subject->projectIds;

        if (!$nameProjects || ($allowedProjectIds !== null && !in_array($conflict->project_id, $allowedProjectIds, true))) {
            return __('Overlaps :start – :end', $replace);
        }

        return __('Overlaps :start – :end (:project)', [...$replace, 'project' => $conflict->project->name ?? __('PTO')]);
    }
}
