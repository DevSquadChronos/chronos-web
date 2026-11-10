<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Phases;

use App\Enums\TimeDoctorImportPhase;
use App\Services\TimeDoctor\Actions\Worklogs\ImportTimeDoctorWorklogs;

class ResolveTimeDoctorPhaseImporter
{
    /** The match is exhaustive, so a new phase without an importer fails static analysis. */
    public function handle(TimeDoctorImportPhase $phase): ImportsTimeDoctorPhase | DispatchesTimeDoctorWindows
    {
        return match ($phase) {
            TimeDoctorImportPhase::Users       => resolve(ImportTimeDoctorUsers::class),
            TimeDoctorImportPhase::Projects    => resolve(ImportTimeDoctorProjects::class),
            TimeDoctorImportPhase::Tasks       => resolve(ImportTimeDoctorTasks::class),
            TimeDoctorImportPhase::Worklogs    => resolve(ImportTimeDoctorWorklogs::class),
            TimeDoctorImportPhase::Memberships => resolve(ImportTimeDoctorMemberships::class),
        };
    }
}
