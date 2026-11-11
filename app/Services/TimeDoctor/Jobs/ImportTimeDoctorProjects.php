<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Jobs;

use App\Enums\TimeDoctorImportEntity;
use App\Enums\TimeDoctorRecordOutcome;
use App\Models\Project;
use App\Models\TimeDoctorConnection;
use App\Services\TimeDoctor\Actions\Connection\EnsureFreshTimeDoctorToken;
use App\Services\TimeDoctor\DTO\TimeDoctorProject;
use App\Services\TimeDoctor\Facades\TimeDoctor;
use Illuminate\Support\Facades\DB;

/** Step 2: creates or links the Time Doctor projects by exact name, then queues the tasks step. */
class ImportTimeDoctorProjects extends ImportTimeDoctorStep
{
    public function handle(EnsureFreshTimeDoctorToken $ensureToken): void
    {
        $connection = TimeDoctorConnection::query()->firstOrFail();
        $token      = $this->tokenFor($connection, $ensureToken);

        $this->report()->working(TimeDoctorImportEntity::Project);

        foreach (TimeDoctor::projects()->list($token, $connection->company_id) as $page) {
            foreach ($page as $timeDoctorProject) {
                $this->report()->record(TimeDoctorImportEntity::Project, DB::transaction(fn(): TimeDoctorRecordOutcome => $this->importProject($timeDoctorProject)));
            }
        }

        $this->batch()?->add(new ImportTimeDoctorTasks($this->organization));
    }

    protected function failedEntity(): TimeDoctorImportEntity
    {
        return TimeDoctorImportEntity::Project;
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
            return $this->reject($timeDoctorProject, __('Name already used by another project.'));
        }

        $project->update(['name' => $timeDoctorProject->name]);

        return TimeDoctorRecordOutcome::Updated;
    }

    private function link(Project $project, TimeDoctorProject $timeDoctorProject): TimeDoctorRecordOutcome
    {
        if ($project->name !== $timeDoctorProject->name) {
            return $this->reject($timeDoctorProject, __('A project with a similar name already exists.'));
        }

        if ($project->time_doctor_id !== null) {
            return $this->reject($timeDoctorProject, __('A project with this name is already linked to another Time Doctor project.'));
        }

        $project->time_doctor_id = $timeDoctorProject->id;

        if ($timeDoctorProject->archived && !$project->isArchived()) {
            $project->archived_at = now();
        }

        $project->save();

        return TimeDoctorRecordOutcome::Updated;
    }

    private function reject(TimeDoctorProject $timeDoctorProject, string $reason): TimeDoctorRecordOutcome
    {
        $this->report()->fail(TimeDoctorImportEntity::Project, $timeDoctorProject->id, $reason, ['name' => $timeDoctorProject->name]);

        return TimeDoctorRecordOutcome::Unchanged;
    }
}
