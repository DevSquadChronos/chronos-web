<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Jobs;

use App\Enums\QueuePriority;
use App\Enums\TimeDoctorImportPhase;
use App\Enums\TimeDoctorImportStatus;
use App\Enums\TimeDoctorRecordOutcome;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeDoctorImport;
use App\Services\TimeDoctor\Actions\Connection\ResolveTimeDoctorConnection;
use App\Services\TimeDoctor\Actions\Connection\ResolveTimeDoctorToken;
use App\Services\TimeDoctor\Actions\Import\StartTimeDoctorImportPhase;
use App\Services\TimeDoctor\Actions\Recording\AttemptTimeDoctorRecord;
use App\Services\TimeDoctor\Actions\Recording\FlushTimeDoctorRecording;
use App\Services\TimeDoctor\Actions\Recording\SkipTimeDoctorRecord;
use App\Services\TimeDoctor\Actions\Recording\StartTimeDoctorPhaseRecording;
use App\Services\TimeDoctor\DTO\TimeDoctorTask;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use App\Services\TimeDoctor\Facades\TimeDoctor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/** Creates the Time Doctor tasks under their imported project, or links the ones that already exist by title. */
class ImportTimeDoctorTasks implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    private const string UNEXPECTED_FAILURE_MESSAGE = 'The import failed unexpectedly. Please try again.';

    public function __construct(
        private readonly Organization $organization,
        private readonly int $importId,
    ) {
        $this->onQueue(QueuePriority::LongTimeout->value);
    }

    public function failed(?Throwable $exception): void
    {
        $this->organization->run(function () use ($exception): void {
            $import = TimeDoctorImport::query()->find($this->importId);

            if (!$import instanceof TimeDoctorImport || $import->isFinished()) {
                return;
            }

            $import->update([
                'status'      => TimeDoctorImportStatus::Failed,
                'last_error'  => $exception instanceof TimeDoctorException ? $exception->getMessage() : self::UNEXPECTED_FAILURE_MESSAGE,
                'finished_at' => now(),
            ]);
        });
    }

    /** @var array<string, ?int> Time Doctor project id => imported project id */
    private array $projectIds = [];

    public function handle(
        StartTimeDoctorImportPhase $startPhase,
        ResolveTimeDoctorConnection $resolveConnection,
        ResolveTimeDoctorToken $resolveToken,
        StartTimeDoctorPhaseRecording $startRecording,
        FlushTimeDoctorRecording $flushRecording,
        AttemptTimeDoctorRecord $attemptRecord,
        SkipTimeDoctorRecord $skipRecord,
    ): void {
        $import = $startPhase->handle($this->importId, TimeDoctorImportPhase::Tasks);

        if ($import === null) {
            return;
        }

        $connection = $resolveConnection->handle($import);
        $token      = $resolveToken->handle($connection);
        $recording  = $startRecording->handle($import, TimeDoctorImportPhase::Tasks);

        try {
            foreach (TimeDoctor::tasks()->list($token, $connection->company_id) as $page) {
                foreach ($page as $timeDoctorTask) {
                    if ($timeDoctorTask->projectId === null) {
                        $skipRecord->handle($recording, $timeDoctorTask->id, __('Task has no project.'), ['name' => $timeDoctorTask->name]);

                        continue;
                    }

                    $projectId = $this->projectIdFor($timeDoctorTask->projectId);

                    if ($projectId === null) {
                        $skipRecord->handle($recording, $timeDoctorTask->id, __('Task project was not imported.'), [
                            'name'                   => $timeDoctorTask->name,
                            'time_doctor_project_id' => $timeDoctorTask->projectId,
                        ]);

                        continue;
                    }

                    $attemptRecord->handle(
                        $recording,
                        $timeDoctorTask->id,
                        fn(): TimeDoctorRecordOutcome => $this->importTask($timeDoctorTask, $projectId),
                        ['name'                       => $timeDoctorTask->name],
                    );
                }
            }
        } finally {
            $flushRecording->handle($recording);
        }
    }

    private function projectIdFor(string $timeDoctorProjectId): ?int
    {
        if (!array_key_exists($timeDoctorProjectId, $this->projectIds)) {
            $id                                     = Project::query()->where('time_doctor_id', $timeDoctorProjectId)->value('id');
            $this->projectIds[$timeDoctorProjectId] = is_numeric($id) ? (int) $id : null;
        }

        return $this->projectIds[$timeDoctorProjectId];
    }

    private function importTask(TimeDoctorTask $timeDoctorTask, int $projectId): TimeDoctorRecordOutcome
    {
        $linked = Task::query()->where('time_doctor_id', $timeDoctorTask->id)->first();

        if ($linked instanceof Task) {
            $linked->fill(['title' => $timeDoctorTask->name, 'project_id' => $projectId]);

            if (!$linked->isDirty()) {
                return TimeDoctorRecordOutcome::Unchanged;
            }

            $linked->save();

            return TimeDoctorRecordOutcome::Updated;
        }

        $sameTitle = Task::query()
            ->where('project_id', $projectId)
            ->whereNull('time_doctor_id')
            ->where('title', $timeDoctorTask->name)
            ->get()
            ->first(fn(Task $task): bool => $task->title === $timeDoctorTask->name);

        if ($sameTitle instanceof Task) {
            $sameTitle->update(['time_doctor_id' => $timeDoctorTask->id]);

            return TimeDoctorRecordOutcome::Updated;
        }

        Task::query()->create([
            'project_id'     => $projectId,
            'title'          => $timeDoctorTask->name,
            'is_ad_hoc'      => false,
            'time_doctor_id' => $timeDoctorTask->id,
        ]);

        return TimeDoctorRecordOutcome::Created;
    }
}
