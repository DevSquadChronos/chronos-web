<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Jobs;

use App\Actions\TimeEntries\RecordTimeEntryAdjustment;
use App\Enums\QueuePriority;
use App\Enums\TimeDoctorImportEntity;
use App\Enums\TimeDoctorImportItemOutcome;
use App\Enums\TimeDoctorImportPhase;
use App\Enums\TimeDoctorImportStatus;
use App\Enums\TimeDoctorImportWindowStatus;
use App\Enums\TimeDoctorRecordOutcome;
use App\Enums\TimeEntryAdjustmentAction;
use App\Enums\TimeEntrySource;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeDoctorImport;
use App\Models\TimeDoctorImportWindow;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\TimeDoctor\Actions\Connection\ResolveTimeDoctorConnection;
use App\Services\TimeDoctor\Actions\Connection\ResolveTimeDoctorToken;
use App\Services\TimeDoctor\Actions\Recording\AttemptTimeDoctorRecord;
use App\Services\TimeDoctor\Actions\Recording\FlushTimeDoctorRecording;
use App\Services\TimeDoctor\Actions\Recording\SkipTimeDoctorRecord;
use App\Services\TimeDoctor\Actions\Worklogs\RefreshTimeDoctorWorklogSummary;
use App\Services\TimeDoctor\DTO\TimeDoctorImportRecording;
use App\Services\TimeDoctor\DTO\TimeDoctorWorklogEntry;
use App\Services\TimeDoctor\Exceptions\TimeDoctorCredentialsMissingException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorInvalidCredentialsException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorLoginLockedException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorRecordRejected;
use App\Services\TimeDoctor\Exceptions\TimeDoctorTwoFactorRequiredException;
use App\Services\TimeDoctor\Facades\TimeDoctor;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Throwable;

/** Imports one Time Doctor user's worklog for one 7-day window. */
class ImportTimeDoctorWorklogWindow implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    private const int REASON_LIMIT = 500;

    /** @var array<string, ?int> Time Doctor project id => imported project id */
    private array $projectIds = [];

    /** @var array<string, ?array{id: int, project_id: int}> Time Doctor task id => imported task */
    private array $tasks = [];

    public function __construct(
        private readonly Organization $organization,
        private readonly int $importId,
        private readonly int $windowId,
    ) {
        $this->onQueue(QueuePriority::LongTimeout->value);
    }

    /**
     * A resume re-queues every pending window while an older, retried job for the same window may still
     * come back; only one of them may write the window at a time, the other is dropped.
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        return [
            new WithoutOverlapping("time-doctor-worklog-window:{$this->windowId}")
                ->dontRelease()
                ->expireAfter((int) config('queue.connections.redis-long-timeout.retry_after')),
        ];
    }

    public function handle(
        ResolveTimeDoctorConnection $resolveConnection,
        ResolveTimeDoctorToken $resolveToken,
        AttemptTimeDoctorRecord $attemptRecord,
        FlushTimeDoctorRecording $flushRecording,
        SkipTimeDoctorRecord $skipRecord,
        RecordTimeEntryAdjustment $recordAdjustment,
        RefreshTimeDoctorWorklogSummary $refreshSummary,
    ): void {
        $import = TimeDoctorImport::query()->find($this->importId);
        $window = $import?->windows()->find($this->windowId);

        if (!$import instanceof TimeDoctorImport || $import->isFinished() || !$window instanceof TimeDoctorImportWindow || $window->status === TimeDoctorImportWindowStatus::Done) {
            return;
        }

        $window->increment('attempts');

        $connection = $resolveConnection->handle($import);
        $token      = $resolveToken->handle($connection);
        $userId     = OrganizationUser::query()
            ->where('organization_id', $import->organization_id)
            ->where('time_doctor_id', $window->time_doctor_user_id)
            ->value('user_id');
        $starter = $import->startedBy;

        if (!is_numeric($userId) || !$starter instanceof User) {
            throw new TimeDoctorRecordRejected(__('The Time Doctor user is no longer linked to a member.'));
        }

        $from    = CarbonImmutable::parse($window->starts_on->toDateString(), 'UTC')->startOfDay();
        $to      = CarbonImmutable::parse($window->ends_on->toDateString(), 'UTC')->addDay()->startOfDay();
        $entries = TimeDoctor::worklogs()->list($token, $connection->company_id, $window->time_doctor_user_id, $from, $to->isFuture() ? now() : $to);

        // Counts live on the window row. Created and updated carry over from earlier attempts (a record written
        // by an earlier attempt reads as unchanged on the re-run); only this window's items are dropped and re-recorded.
        $import->items()->where('time_doctor_import_window_id', $window->id)->delete();

        $recording = new TimeDoctorImportRecording(
            $import,
            TimeDoctorImportPhase::Worklogs,
            created: $window->created,
            updated: $window->updated,
            window: $window,
        );

        try {
            foreach ($entries as $entry) {
                if ($entry->isRunning()) {
                    continue;
                }

                $attemptRecord->handle(
                    $recording,
                    $this->keyFor($entry),
                    fn(): TimeDoctorRecordOutcome => $this->importEntry($starter, (int) $userId, $entry, $recording, $skipRecord, $recordAdjustment),
                    $this->contextFor($entry),
                );
            }
        } finally {
            $flushRecording->handle($recording);
        }

        $window->update(['status' => TimeDoctorImportWindowStatus::Done, 'last_error' => null]);

        $refreshSummary->handle($import);
    }

    /**
     * A login that fails fails the whole import; anything else fails only this window and the others carry on.
     * Runs in the job's organization explicitly: a job that exceeds its attempts is failed before
     * QueueTenancyBootstrapper initializes tenancy for it.
     */
    public function failed(?Throwable $exception): void
    {
        $this->organization->run(function () use ($exception): void {
            $import = TimeDoctorImport::query()->find($this->importId);
            $window = $import?->windows()->find($this->windowId);

            if (!$import instanceof TimeDoctorImport || $import->isFinished()) {
                return;
            }

            if ($this->abortsImport($exception)) {
                $import->update([
                    'status'      => TimeDoctorImportStatus::Failed,
                    'last_error'  => $exception?->getMessage(),
                    'finished_at' => now(),
                ]);

                return;
            }

            if (!$window instanceof TimeDoctorImportWindow || $window->status !== TimeDoctorImportWindowStatus::Pending) {
                return;
            }

            $reason = $exception instanceof TimeDoctorException || $exception instanceof TimeDoctorRecordRejected
                ? $exception->getMessage()
                : __('The worklog for this week could not be imported.');

            $this->failWindow($import, $window, $reason);

            resolve(RefreshTimeDoctorWorklogSummary::class)->handle($import);
        });
    }

    private function abortsImport(?Throwable $exception): bool
    {
        return $exception instanceof TimeDoctorCredentialsMissingException
            || $exception instanceof TimeDoctorInvalidCredentialsException
            || $exception instanceof TimeDoctorLoginLockedException
            || $exception instanceof TimeDoctorTwoFactorRequiredException;
    }

    /** Marks only this window failed and lists it (user, week, reason); other windows carry on. */
    private function failWindow(TimeDoctorImport $import, TimeDoctorImportWindow $window, string $reason): void
    {
        $window->items()->delete();

        $userId = OrganizationUser::query()
            ->where('organization_id', $import->organization_id)
            ->where('time_doctor_id', $window->time_doctor_user_id)
            ->value('user_id');

        $import->items()->create([
            'time_doctor_import_window_id' => $window->id,
            'entity'                       => TimeDoctorImportEntity::TimeEntry,
            'outcome'                      => TimeDoctorImportItemOutcome::Failed,
            'external_id'                  => $window->time_doctor_user_id,
            'reason'                       => $reason,
            'context'                      => [
                'time_doctor_user_id' => $window->time_doctor_user_id,
                'user_id'             => is_numeric($userId) ? (int) $userId : null,
                'starts_on'           => $window->starts_on->toDateString(),
                'ends_on'             => $window->ends_on->toDateString(),
            ],
        ]);

        $window->update([
            'status'     => TimeDoctorImportWindowStatus::Failed,
            'last_error' => $reason,
            'skipped'    => 0,
            'failed'     => 1,
        ]);
    }

    /**
     * Identity of a Time Doctor entry. Two entries with the same user, start, mode and task collapse into one
     * time entry; the last one seen wins.
     */
    private function keyFor(TimeDoctorWorklogEntry $entry): string
    {
        return hash('sha256', implode('|', [
            $entry->userId,
            $entry->start->utc()->format('Y-m-d\TH:i:s.v\Z'),
            $entry->mode ?? '',
            $entry->taskId ?? '',
        ]));
    }

    /** @return array<string, mixed> */
    private function contextFor(TimeDoctorWorklogEntry $entry): array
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

    /** Creates or updates the entry's time entry; imported time never overwrites time already in Chronos. */
    private function importEntry(
        User $starter,
        int $userId,
        TimeDoctorWorklogEntry $entry,
        TimeDoctorImportRecording $recording,
        SkipTimeDoctorRecord $skipRecord,
        RecordTimeEntryAdjustment $recordAdjustment,
    ): TimeDoctorRecordOutcome {
        $key       = $this->keyFor($entry);
        $existing  = TimeEntry::withTrashed()->where('time_doctor_key', $key)->first();
        $startedAt = $entry->start->utc();
        $endedAt   = $startedAt->addSeconds((int) $entry->time);

        // A person's edit in Chronos (which records the before/after changes) is never overwritten by a re-run.
        if ($existing instanceof TimeEntry && ($existing->trashed() || $existing->adjustments()->whereNotNull('changes')->exists())) {
            return TimeDoctorRecordOutcome::Unchanged;
        }

        $overlaps = TimeEntry::query()
            ->where('user_id', $userId)
            ->overlapping($startedAt, $endedAt)
            ->when($existing instanceof TimeEntry, fn($query) => $query->whereKeyNot($existing?->id))
            ->exists();

        if ($overlaps) {
            $skipRecord->handle($recording, $key, __('overlaps an existing time entry'), $this->contextFor($entry));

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

        // The manual-entry reason exactly as in Time Doctor, capped to the adjustment column; empty when blank.
        $reason          = $isManual && trim((string) $entry->reason) !== '' ? mb_substr((string) $entry->reason, 0, self::REASON_LIMIT) : '';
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
            $recordAdjustment->handle(
                $timeEntry,
                $starter,
                $created ? TimeEntryAdjustmentAction::Created : TimeEntryAdjustmentAction::Updated,
                $reason,
            );
        }

        return $created ? TimeDoctorRecordOutcome::Created : TimeDoctorRecordOutcome::Updated;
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
