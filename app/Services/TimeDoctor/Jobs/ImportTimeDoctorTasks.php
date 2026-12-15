<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Jobs;

use App\Enums\TimeDoctorImportEntity;
use App\Enums\TimeDoctorRecordOutcome;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeDoctorConnection;
use App\Services\TimeDoctor\Actions\Connection\EnsureFreshTimeDoctorToken;
use App\Services\TimeDoctor\DTO\TimeDoctorTask;
use App\Services\TimeDoctor\Facades\TimeDoctor;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Step 3: creates or links the Time Doctor tasks inside their imported project, then queues the planning step. */
class ImportTimeDoctorTasks extends ImportTimeDoctorStep
{
    /** @var array<string, ?int> Time Doctor project id => imported project id */
    private array $projectIds = [];

    /**
     * @throws Throwable
     */
    public function handle(EnsureFreshTimeDoctorToken $ensureToken): void
    {
        $connection = TimeDoctorConnection::query()->firstOrFail();
        $token      = $this->tokenFor($connection, $ensureToken);

        $this->working(TimeDoctorImportEntity::Task);

        foreach (TimeDoctor::tasks()->list($token, $connection->company_id) as $page) {
            foreach ($page as $timeDoctorTask) {
                $projectId = $timeDoctorTask->projectId === null ? null : $this->projectIdFor($timeDoctorTask->projectId);

                if ($projectId === null) {
                    $reason = $timeDoctorTask->projectId === null ? __('Task has no project.') : __('Task project was not imported.');

                    $this->report()->skip(TimeDoctorImportEntity::Task, $timeDoctorTask->id, $reason, ['name' => $timeDoctorTask->name]);

                    continue;
                }

                $this->report()->record(TimeDoctorImportEntity::Task, DB::transaction(fn(): TimeDoctorRecordOutcome => $this->importTask($timeDoctorTask, $projectId)));
            }
        }

        $this->batch()?->add(new PlanTimeDoctorWorklogWindows($this->organization));
    }

    protected function failedEntity(): TimeDoctorImportEntity
    {
        return TimeDoctorImportEntity::Task;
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
            return $this->updateLinkedTask($linked, $timeDoctorTask, $projectId);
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

    private function updateLinkedTask(Task $linked, TimeDoctorTask $timeDoctorTask, int $projectId): TimeDoctorRecordOutcome
    {
        $linked->fill(['title' => $timeDoctorTask->name, 'project_id' => $projectId]);

        if (!$linked->isDirty()) {
            return TimeDoctorRecordOutcome::Unchanged;
        }

        $linked->save();

        return TimeDoctorRecordOutcome::Updated;
    }
}
