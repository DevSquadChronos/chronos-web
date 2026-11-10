<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Worklogs;

use App\Actions\TimeEntries\RecordTimeEntryAdjustment;
use App\Enums\TimeDoctorRecordOutcome;
use App\Enums\TimeEntryAdjustmentAction;
use App\Enums\TimeEntrySource;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\TimeDoctor\Actions\Recording\SkipTimeDoctorRecord;
use App\Services\TimeDoctor\DTO\TimeDoctorImportRecording;
use App\Services\TimeDoctor\DTO\TimeDoctorWorklogEntry;

class ImportTimeDoctorWorklogEntry
{
    private const int REASON_LIMIT = 500;

    /** @var array<string, ?int> Time Doctor project id => imported project id */
    private array $projectIds = [];

    /** @var array<string, ?array{id: int, project_id: int}> Time Doctor task id => imported task */
    private array $tasks = [];

    public function __construct(
        private readonly RecordTimeEntryAdjustment $recordAdjustment,
        private readonly SkipTimeDoctorRecord $skipRecord,
    ) {}

    /**
     * Identity of a Time Doctor entry. Two entries with the same user, start, mode and task collapse into one
     * time entry; the last one seen wins.
     */
    public static function keyFor(TimeDoctorWorklogEntry $entry): string
    {
        return hash('sha256', implode('|', [
            $entry->userId,
            $entry->start->utc()->format('Y-m-d\TH:i:s.v\Z'),
            $entry->mode ?? '',
            $entry->taskId ?? '',
        ]));
    }

    /** Creates or updates the entry's time entry; imported time never overwrites time already in Chronos. */
    public function handle(User $starter, int $userId, TimeDoctorWorklogEntry $entry, TimeDoctorImportRecording $recording): TimeDoctorRecordOutcome
    {
        $key       = self::keyFor($entry);
        $existing  = TimeEntry::withTrashed()->where('time_doctor_key', $key)->first();
        $startedAt = $entry->start->utc();
        $endedAt   = $startedAt->addSeconds((int) $entry->time);

        if ($existing instanceof TimeEntry && ($existing->trashed() || $this->editedByAPerson($existing))) {
            return TimeDoctorRecordOutcome::Unchanged;
        }

        $overlaps = TimeEntry::query()
            ->where('user_id', $userId)
            ->overlapping($startedAt, $endedAt)
            ->when($existing instanceof TimeEntry, fn($query) => $query->whereKeyNot($existing?->id))
            ->exists();

        if ($overlaps) {
            $this->skipRecord->handle($recording, $key, __('overlaps an existing time entry'), $this->context($entry));

            return TimeDoctorRecordOutcome::Skipped;
        }

        [$projectId, $taskId] = $this->links($entry);
        $isManual             = $entry->mode === 'manual';
        $seconds              = (int) $entry->time;

        $timeEntry = $existing ?? new TimeEntry();
        $timeEntry->fill([
            'project_id'       => $projectId,
            'task_id'          => $taskId,
            'source'           => $isManual ? TimeEntrySource::Manual : TimeEntrySource::Tracked,
            'user_id'          => $userId,
            'started_at'       => $startedAt,
            'ended_at'         => $endedAt,
            'captured_seconds' => $seconds,
            'tracked_seconds'  => $seconds,
            'time_doctor_key'  => $key,
        ]);

        $created = !$timeEntry->exists;
        $changed = $created || $timeEntry->isDirty();

        $reason          = $isManual ? $this->reasonFor($entry) : '';
        $needsAdjustment = $reason !== '' && ($created || !$timeEntry->adjustments()->where('reason', $reason)->exists());

        if ($needsAdjustment) {
            $timeEntry->fill(['manually_adjusted_at' => now()]);
            $changed = true;
        }

        if (!$changed) {
            return TimeDoctorRecordOutcome::Unchanged;
        }

        $timeEntry->save();

        if ($needsAdjustment) {
            $this->recordAdjustment->handle(
                $timeEntry,
                $starter,
                $created ? TimeEntryAdjustmentAction::Created : TimeEntryAdjustmentAction::Updated,
                $reason,
            );
        }

        return $created ? TimeDoctorRecordOutcome::Created : TimeDoctorRecordOutcome::Updated;
    }

    /** @return array<string, mixed> */
    public function context(TimeDoctorWorklogEntry $entry): array
    {
        return [
            'time_doctor_user_id' => $entry->userId,
            'started_at'          => $entry->start->utc()->format('Y-m-d\TH:i:s.v\Z'),
            'seconds'             => $entry->time,
            'mode'                => $entry->mode,
            'project_name'        => $entry->projectName,
            'task_name'           => $entry->taskName,
        ];
    }

    /** The manual-entry reason exactly as in Time Doctor, capped to the adjustment column; empty when blank. */
    private function reasonFor(TimeDoctorWorklogEntry $entry): string
    {
        $reason = (string) $entry->reason;

        return trim($reason) === '' ? '' : mb_substr($reason, 0, self::REASON_LIMIT);
    }

    /** A person's edit in Chronos (which records the before/after changes) is never overwritten by a re-run. */
    private function editedByAPerson(TimeEntry $existing): bool
    {
        return $existing->adjustments()->whereNotNull('changes')->exists();
    }

    /**
     * A task whose project differs from the resolved project is dropped; a task alone brings its project.
     *
     * @return array{0: ?int, 1: ?int}
     */
    private function links(TimeDoctorWorklogEntry $entry): array
    {
        $projectId = $entry->projectId === null ? null : $this->projectIdFor($entry->projectId);
        $task      = $entry->taskId === null ? null : $this->taskFor($entry->taskId);

        if ($task === null) {
            return [$projectId, null];
        }

        if ($projectId === null) {
            return [$task['project_id'], $task['id']];
        }

        return [$projectId, $task['project_id'] === $projectId ? $task['id'] : null];
    }

    private function projectIdFor(string $timeDoctorProjectId): ?int
    {
        if (!array_key_exists($timeDoctorProjectId, $this->projectIds)) {
            $id                                     = Project::query()->where('time_doctor_id', $timeDoctorProjectId)->value('id');
            $this->projectIds[$timeDoctorProjectId] = is_numeric($id) ? (int) $id : null;
        }

        return $this->projectIds[$timeDoctorProjectId];
    }

    /** @return ?array{id: int, project_id: int} */
    private function taskFor(string $timeDoctorTaskId): ?array
    {
        if (!array_key_exists($timeDoctorTaskId, $this->tasks)) {
            $task                           = Task::query()->where('time_doctor_id', $timeDoctorTaskId)->first(['id', 'project_id']);
            $this->tasks[$timeDoctorTaskId] = $task instanceof Task ? ['id' => $task->id, 'project_id' => $task->project_id] : null;
        }

        return $this->tasks[$timeDoctorTaskId];
    }
}
