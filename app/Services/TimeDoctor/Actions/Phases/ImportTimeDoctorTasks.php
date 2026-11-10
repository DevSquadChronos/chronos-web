<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Phases;

use App\Enums\TimeDoctorRecordOutcome;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeDoctorConnection;
use App\Models\TimeDoctorImport;
use App\Services\TimeDoctor\Actions\Recording\AttemptTimeDoctorRecord;
use App\Services\TimeDoctor\Actions\Recording\SkipTimeDoctorRecord;
use App\Services\TimeDoctor\DTO\TimeDoctorImportRecording;
use App\Services\TimeDoctor\DTO\TimeDoctorTask;
use App\Services\TimeDoctor\Facades\TimeDoctor;

class ImportTimeDoctorTasks implements ImportsTimeDoctorPhase
{
    /** @var array<string, ?int> Time Doctor project id => imported project id */
    private array $projectIds = [];

    public function __construct(
        private readonly AttemptTimeDoctorRecord $attemptRecord,
        private readonly SkipTimeDoctorRecord $skipRecord,
    ) {}

    public function handle(TimeDoctorImport $import, TimeDoctorConnection $connection, string $token, TimeDoctorImportRecording $recording): void
    {
        $this->projectIds = [];

        foreach (TimeDoctor::tasks()->list($token, $connection->company_id) as $page) {
            foreach ($page as $timeDoctorTask) {
                if ($timeDoctorTask->projectId === null) {
                    $this->skipRecord->handle($recording, $timeDoctorTask->id, __('Task has no project.'), ['name' => $timeDoctorTask->name]);

                    continue;
                }

                $projectId = $this->projectIdFor($timeDoctorTask->projectId);

                if ($projectId === null) {
                    $this->skipRecord->handle($recording, $timeDoctorTask->id, __('Task project was not imported.'), [
                        'name'                   => $timeDoctorTask->name,
                        'time_doctor_project_id' => $timeDoctorTask->projectId,
                    ]);

                    continue;
                }

                $this->attemptRecord->handle(
                    $recording,
                    $timeDoctorTask->id,
                    fn(): TimeDoctorRecordOutcome => $this->importOne($timeDoctorTask, $projectId),
                    ['name'                       => $timeDoctorTask->name],
                );
            }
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

    private function importOne(TimeDoctorTask $timeDoctorTask, int $projectId): TimeDoctorRecordOutcome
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
