<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Import;

use App\Enums\TimeDoctorImportPhase;
use App\Enums\TimeDoctorImportStatus;
use App\Models\Organization;
use App\Models\TimeDoctorImport;
use App\Services\TimeDoctor\Actions\Connection\ResolveTimeDoctorConnection;
use App\Services\TimeDoctor\Actions\Connection\ResolveTimeDoctorToken;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use Illuminate\Support\Facades\Bus;

class QueueTimeDoctorImport
{
    public function __construct(
        private readonly ResolveTimeDoctorConnection $resolveConnection,
        private readonly ResolveTimeDoctorToken $resolveToken,
    ) {}

    /**
     * Logs in once, so no job has to deal with an expired token, then queues one job per phase, from the
     * import's current phase to the last. A job runs only when the one before it succeeded, so a failed phase
     * stops the import where a resume can pick it up. A login that fails fails the import without queueing it.
     */
    public function handle(TimeDoctorImport $import): void
    {
        try {
            $this->resolveToken->handle($this->resolveConnection->handle($import), forceLogin: true);
        } catch (TimeDoctorException $exception) {
            $import->update([
                'status'      => TimeDoctorImportStatus::Failed,
                'last_error'  => $exception->getMessage(),
                'finished_at' => now(),
            ]);

            return;
        }

        /** @var Organization $organization */
        $organization = tenant();
        $phase        = $import->current_phase ?? TimeDoctorImportPhase::first();

        Bus::chain(
            array_map(fn(TimeDoctorImportPhase $remaining) => new ($remaining->job())($organization, $import->id), $phase->remaining()),
        )->dispatch();
    }
}
