<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Import;

use App\Enums\TimeDoctorImportStatus;
use App\Models\Organization;
use App\Models\TimeDoctorImport;
use App\Services\TimeDoctor\Actions\Connection\LockTimeDoctorConnectionForImport;
use App\Services\TimeDoctor\Exceptions\TimeDoctorImportRejected;
use App\Services\TimeDoctor\Jobs\RunTimeDoctorImportJob;
use Illuminate\Support\Facades\DB;

class ResumeTimeDoctorImport
{
    public function __construct(private readonly LockTimeDoctorConnectionForImport $lockConnection) {}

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

        /** @var Organization $organization */
        $organization = tenant();

        RunTimeDoctorImportJob::dispatch($organization, $import->id);

        return $import;
    }
}
