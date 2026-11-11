<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Import;

use App\Enums\TimeDoctorImportStatus;
use App\Models\TimeDoctorImport;
use App\Services\TimeDoctor\Actions\Connection\LockTimeDoctorConnectionForImport;
use App\Services\TimeDoctor\Exceptions\TimeDoctorImportRejected;
use Illuminate\Support\Facades\DB;

class ResumeTimeDoctorImport
{
    public function __construct(
        private readonly LockTimeDoctorConnectionForImport $lockConnection,
        private readonly QueueTimeDoctorImport $queueImport,
    ) {}

    /** @throws TimeDoctorImportRejected */
    public function handle(TimeDoctorImport $import): TimeDoctorImport
    {
        DB::transaction(function () use ($import): void {
            $this->lockConnection->handle();

            $import->refresh();

            if ($import->status !== TimeDoctorImportStatus::Failed) {
                throw TimeDoctorImportRejected::notResumable();
            }

            $import->update([
                'status'      => TimeDoctorImportStatus::Pending,
                'last_error'  => null,
                'finished_at' => null,
            ]);
        });

        $this->queueImport->handle($import);

        return $import;
    }
}
