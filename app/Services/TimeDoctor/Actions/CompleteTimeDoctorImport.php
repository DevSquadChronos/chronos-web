<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions;

use App\Enums\TimeDoctorImportStatus;
use App\Models\TimeDoctorImport;

class CompleteTimeDoctorImport
{
    public function __construct(private readonly ClearTimeDoctorCredentials $clearCredentials) {}

    public function handle(TimeDoctorImport $import): void
    {
        $summary          = $import->summary ?? [];
        $summary['notes'] = [
            __('Imported members have the Developer role. The Admin Dashboard only counts Developer-role hours until an admin changes their roles.'),
        ];

        $import->update([
            'status'        => $import->items()->exists() ? TimeDoctorImportStatus::CompletedWithFailures : TimeDoctorImportStatus::Completed,
            'current_phase' => null,
            'finished_at'   => now(),
            'summary'       => $summary,
        ]);

        $this->clearCredentials->handle($import);
    }
}
