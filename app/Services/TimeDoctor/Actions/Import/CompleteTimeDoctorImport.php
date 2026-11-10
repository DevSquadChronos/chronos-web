<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Import;

use App\Enums\TimeDoctorImportItemOutcome;
use App\Enums\TimeDoctorImportStatus;
use App\Models\TimeDoctorImport;

class CompleteTimeDoctorImport
{
    public function handle(TimeDoctorImport $import): void
    {
        $summary          = $import->summary ?? [];
        $summary['notes'] = [
            __('Imported members have the Developer role. The Admin Dashboard only counts Developer-role hours until an admin changes their roles.'),
        ];

        $import->update([
            'status'        => $import->items()->where('outcome', TimeDoctorImportItemOutcome::Failed)->exists() ? TimeDoctorImportStatus::CompletedWithFailures : TimeDoctorImportStatus::Completed,
            'current_phase' => null,
            'finished_at'   => now(),
            'summary'       => $summary,
        ]);
    }
}
