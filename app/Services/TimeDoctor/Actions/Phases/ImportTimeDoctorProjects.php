<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Phases;

use App\Enums\TimeDoctorRecordOutcome;
use App\Models\Project;
use App\Models\TimeDoctorConnection;
use App\Models\TimeDoctorImport;
use App\Services\TimeDoctor\Actions\Recording\AttemptTimeDoctorRecord;
use App\Services\TimeDoctor\DTO\TimeDoctorImportRecording;
use App\Services\TimeDoctor\DTO\TimeDoctorProject;
use App\Services\TimeDoctor\Exceptions\TimeDoctorRecordRejected;
use App\Services\TimeDoctor\Facades\TimeDoctor;

class ImportTimeDoctorProjects implements ImportsTimeDoctorPhase
{
    public function __construct(private readonly AttemptTimeDoctorRecord $attemptRecord) {}

    public function handle(TimeDoctorImport $import, TimeDoctorConnection $connection, string $token, TimeDoctorImportRecording $recording): void
    {
        foreach (TimeDoctor::projects()->list($token, $connection->company_id) as $page) {
            foreach ($page as $timeDoctorProject) {
                $this->attemptRecord->handle(
                    $recording,
                    $timeDoctorProject->id,
                    fn(): TimeDoctorRecordOutcome => $this->importOne($timeDoctorProject),
                    ['name'                       => $timeDoctorProject->name],
                );
            }
        }
    }

    private function importOne(TimeDoctorProject $timeDoctorProject): TimeDoctorRecordOutcome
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
