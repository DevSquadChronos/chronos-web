<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Jobs;

use App\Enums\QueuePriority;
use App\Enums\TimeDoctorImportPhase;
use App\Enums\TimeDoctorImportStatus;
use App\Enums\TimeDoctorRecordOutcome;
use App\Models\Organization;
use App\Models\Project;
use App\Models\TimeDoctorImport;
use App\Services\TimeDoctor\Actions\Connection\ResolveTimeDoctorConnection;
use App\Services\TimeDoctor\Actions\Connection\ResolveTimeDoctorToken;
use App\Services\TimeDoctor\Actions\Import\StartTimeDoctorImportPhase;
use App\Services\TimeDoctor\Actions\Recording\AttemptTimeDoctorRecord;
use App\Services\TimeDoctor\Actions\Recording\FlushTimeDoctorRecording;
use App\Services\TimeDoctor\Actions\Recording\StartTimeDoctorPhaseRecording;
use App\Services\TimeDoctor\DTO\TimeDoctorProject;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorRecordRejected;
use App\Services\TimeDoctor\Facades\TimeDoctor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/** Creates the Time Doctor projects, or links the ones that already exist under the same name. */
class ImportTimeDoctorProjects implements ShouldQueue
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

    public function handle(
        StartTimeDoctorImportPhase $startPhase,
        ResolveTimeDoctorConnection $resolveConnection,
        ResolveTimeDoctorToken $resolveToken,
        StartTimeDoctorPhaseRecording $startRecording,
        FlushTimeDoctorRecording $flushRecording,
        AttemptTimeDoctorRecord $attemptRecord,
    ): void {
        $import = $startPhase->handle($this->importId, TimeDoctorImportPhase::Projects);

        if ($import === null) {
            return;
        }

        $connection = $resolveConnection->handle($import);
        $token      = $resolveToken->handle($connection);
        $recording  = $startRecording->handle($import, TimeDoctorImportPhase::Projects);

        try {
            foreach (TimeDoctor::projects()->list($token, $connection->company_id) as $page) {
                foreach ($page as $timeDoctorProject) {
                    $attemptRecord->handle(
                        $recording,
                        $timeDoctorProject->id,
                        fn(): TimeDoctorRecordOutcome => $this->importProject($timeDoctorProject),
                        ['name'                       => $timeDoctorProject->name],
                    );
                }
            }
        } finally {
            $flushRecording->handle($recording);
        }
    }

    private function importProject(TimeDoctorProject $timeDoctorProject): TimeDoctorRecordOutcome
    {
        $linked = Project::query()->where('time_doctor_id', $timeDoctorProject->id)->first();

        if ($linked instanceof Project) {
            return $this->rename($linked, $timeDoctorProject);
        }

        $sameName = Project::query()->where('name', $timeDoctorProject->name)->first();

        if ($sameName instanceof Project) {
            return $this->link($sameName, $timeDoctorProject);
        }

        $project              = new Project(['name' => $timeDoctorProject->name, 'time_doctor_id' => $timeDoctorProject->id]);
        $project->archived_at = $timeDoctorProject->archived ? now() : null;
        $project->save();

        return TimeDoctorRecordOutcome::Created;
    }

    private function rename(Project $project, TimeDoctorProject $timeDoctorProject): TimeDoctorRecordOutcome
    {
        if ($project->name === $timeDoctorProject->name) {
            return TimeDoctorRecordOutcome::Unchanged;
        }

        $taken = Project::query()->where('name', $timeDoctorProject->name)->whereKeyNot($project->id)->exists();

        if ($taken) {
            throw new TimeDoctorRecordRejected(__('Name already used by another project.'));
        }

        $project->update(['name' => $timeDoctorProject->name]);

        return TimeDoctorRecordOutcome::Updated;
    }

    private function link(Project $project, TimeDoctorProject $timeDoctorProject): TimeDoctorRecordOutcome
    {
        if ($project->name !== $timeDoctorProject->name) {
            throw new TimeDoctorRecordRejected(__('A project with a similar name already exists.'));
        }

        if ($project->time_doctor_id !== null) {
            throw new TimeDoctorRecordRejected(__('A project with this name is already linked to another Time Doctor project.'));
        }

        $project->time_doctor_id = $timeDoctorProject->id;

        if ($timeDoctorProject->archived && !$project->isArchived()) {
            $project->archived_at = now();
        }

        $project->save();

        return TimeDoctorRecordOutcome::Updated;
    }
}
