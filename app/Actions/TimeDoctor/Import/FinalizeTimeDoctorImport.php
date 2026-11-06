<?php

declare(strict_types = 1);

namespace App\Actions\TimeDoctor\Import;

use App\Enums\TimeDoctorImportStatus;
use App\Models\TimeDoctorImport;

class FinalizeTimeDoctorImport
{
    public function complete(TimeDoctorImport $import): void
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

        $this->clearCredentials($import);
    }

    /** The phase pointer is kept so a resume continues where the import stopped. */
    public function fail(TimeDoctorImport $import, string $message): void
    {
        $import->update([
            'status'      => TimeDoctorImportStatus::Failed,
            'last_error'  => $message,
            'finished_at' => now(),
        ]);

        $this->clearCredentials($import);
    }

    private function clearCredentials(TimeDoctorImport $import): void
    {
        $connection = $import->connection;

        if ($connection !== null && ($connection->credentialsAreStored() || $connection->token !== null)) {
            $connection->clearCredentials();
        }
    }
}
