<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Import;

use App\Enums\TimeDoctorImportPhase;
use App\Enums\TimeDoctorImportStatus;
use App\Models\Organization;
use App\Models\TimeDoctorImport;
use App\Models\User;
use App\Services\TimeDoctor\Actions\Connection\LockTimeDoctorConnectionForImport;
use App\Services\TimeDoctor\Exceptions\TimeDoctorImportRejected;
use App\Services\TimeDoctor\Jobs\RunTimeDoctorImportJob;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class StartTimeDoctorImport
{
    public function __construct(private readonly LockTimeDoctorConnectionForImport $lockConnection) {}

    /** @throws TimeDoctorImportRejected */
    public function handle(User $user, ?CarbonInterface $startDate): TimeDoctorImport
    {
        $import = DB::transaction(function () use ($user, $startDate): TimeDoctorImport {
            $connection = $this->lockConnection->handle();

            return TimeDoctorImport::query()->create([
                'time_doctor_connection_id' => $connection->id,
                'started_by_user_id'        => $user->id,
                'start_date'                => $startDate?->toDateString(),
                'status'                    => TimeDoctorImportStatus::Pending,
                'current_phase'             => TimeDoctorImportPhase::first(),
                'total_steps'               => TimeDoctorImportPhase::total(),
                'completed_steps'           => 0,
            ]);
        });

        /** @var Organization $organization */
        $organization = tenant();

        RunTimeDoctorImportJob::dispatch($organization, $import->id);

        return $import;
    }
}
