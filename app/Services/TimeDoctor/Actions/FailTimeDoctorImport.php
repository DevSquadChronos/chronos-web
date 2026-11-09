<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions;

use App\Enums\TimeDoctorImportStatus;
use App\Models\TimeDoctorImport;

class FailTimeDoctorImport
{
    public function __construct(private readonly ClearTimeDoctorCredentials $clearCredentials) {}

    /** The phase pointer is kept so a resume continues where the import stopped. */
    public function handle(TimeDoctorImport $import, string $message): void
    {
        $import->update([
            'status'      => TimeDoctorImportStatus::Failed,
            'last_error'  => $message,
            'finished_at' => now(),
        ]);

        $this->clearCredentials->handle($import);
    }
}
