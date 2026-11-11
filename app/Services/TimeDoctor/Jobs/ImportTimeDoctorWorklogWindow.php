<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Jobs;

use App\Actions\TimeEntries\RecordTimeEntryAdjustment;
use App\Enums\QueuePriority;
use App\Enums\TimeDoctorImportEntity;
use App\Enums\TimeDoctorRecordOutcome;
use App\Enums\TimeEntryAdjustmentAction;
use App\Enums\TimeEntrySource;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeDoctorConnection;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\TimeDoctor\Actions\Connection\EnsureFreshTimeDoctorToken;
use App\Services\TimeDoctor\Actions\Import\FinishTimeDoctorImport;
use App\Services\TimeDoctor\Actions\Import\TimeDoctorImportReport;
use App\Services\TimeDoctor\DTO\TimeDoctorWorklogEntry;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use App\Services\TimeDoctor\Facades\TimeDoctor;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Imports one Time Doctor user's worklog for one 7-day window, then makes the user a member of the projects they logged time on. */
class ImportTimeDoctorWorklogWindow implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    private const int REASON_LIMIT = 500;

    /** @var array<string, ?int> Time Doctor project id => imported project id */
    private array $projectIds = [];

    /** @var array<string, ?array{id: int, project_id: int}> Time Doctor task id => imported task */
    private array $tasks = [];

    public function __construct(
        private readonly Organization $organization,
        private readonly string $timeDoctorUserId,
        private readonly CarbonImmutable $startsOn,
        private readonly CarbonImmutable $endsOn,
    ) {
        $this->onQueue(QueuePriority::LongTimeout->value);
    }

    public function startsOn(): string
    {
        return $this->startsOn->toDateString();
    }

    public function endsOn(): string
    {
        return $this->endsOn->toDateString();
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function failed(?Throwable $exception): void
    {
        $this->report()->fail(
            TimeDoctorImportEntity::TimeEntry,
            $this->timeDoctorUserId,
            $exception instanceof TimeDoctorException ? $exception->getMessage() : __('The worklog for this week could not be imported.'),
            $this->windowContext(),
        );

        FinishTimeDoctorImport::whenOver($this->batch(), $this->organization->id);
    }

    public function handle(RecordTimeEntryAdjustment $recordAdjustment, EnsureFreshTimeDoctorToken $ensureToken): void
    {
        $connection = TimeDoctorConnection::query()->firstOrFail();
        $author     = $connection->importStartedBy;
        $userId     = OrganizationUser::query()
            ->where('organization_id', $this->organization->id)
            ->where('time_doctor_id', $this->timeDoctorUserId)
            ->value('user_id');

        if (!is_numeric($userId) || !$author instanceof User) {
            $this->report()->fail(TimeDoctorImportEntity::TimeEntry, $this->timeDoctorUserId, __('The Time Doctor user is no longer linked to a member.'), $this->windowContext());

            return;
        }

        $from    = $this->startsOn->startOfDay();
        $to      = $this->endsOn->addDay()->startOfDay();
        $entries = TimeDoctor::worklogs()->list($ensureToken->handle($connection, forceLogin: $this->attempts() > 1), $connection->company_id, $this->timeDoctorUserId, $from, $to->isFuture() ? now() : $to);

        foreach ($entries as $entry) {
            if ($entry->isRunning()) {
                continue;
            }

            $this->report()->record(TimeDoctorImportEntity::TimeEntry, DB::transaction(fn(): TimeDoctorRecordOutcome => $this->importEntry($author, (int) $userId, $entry, $recordAdjustment)));
        }

        $this->ensureMemberships((int) $userId, $from, $to);
    }

    private function report(): TimeDoctorImportReport
    {
        return new TimeDoctorImportReport((string) $this->batchId);
    }

    /** @return array<string, mixed> */
    private function windowContext(): array
    {
        return [
            'timeDoctorUserId' => $this->timeDoctorUserId,
            'startsOn'         => $this->startsOn->toDateString(),
            'endsOn'           => $this->endsOn->toDateString(),
        ];
    }

    /** Makes the user a member of every project they have imported time on in this window. */
    private function ensureMemberships(int $userId, CarbonImmutable $from, CarbonImmutable $to): void
    {
        $projectIds = TimeEntry::query()
            ->where('user_id', $userId)
            ->whereNotNull('time_doctor_key')
            ->whereNotNull('project_id')
            ->where('started_at', '>=', $from)
            ->where('started_at', '<', $to)
            ->distinct()
            ->pluck('project_id');

        foreach ($projectIds as $projectId) {
            $inserted = DB::table('project_user')->insertOrIgnore([
                'organization_id' => $this->organization->id,
                'project_id'      => $projectId,
                'user_id'         => $userId,
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);

            if ($inserted === 1) {
                $this->report()->record(TimeDoctorImportEntity::ProjectMember, TimeDoctorRecordOutcome::Created);
            }
        }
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
            'startedAt'   => $entry->start->utc()->format('Y-m-d\TH:i:s.v\Z'),
            'projectName' => $entry->projectName,
            'taskName'    => $entry->taskName,
        ];
    }

    /** Creates or updates the entry's time entry; imported time never overwrites time already in Chronos. */
    private function importEntry(
        User $author,
        int $userId,
        TimeDoctorWorklogEntry $entry,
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
            $this->report()->skip(TimeDoctorImportEntity::TimeEntry, $key, __('overlaps an existing time entry'), $this->contextFor($entry));

            return TimeDoctorRecordOutcome::Unchanged;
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
                $author,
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
