<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Import;

use App\Events\TimeDoctorImportProgressed;
use App\Http\Resources\TimeDoctorImportResource;
use App\Models\Organization;
use App\Models\TimeDoctorConnection;
use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Cache;

/**
 * Batch `progress` callback: tells the integration page where the import stands. Updates are spaced out, since a
 * batch can hold hundreds of jobs; a phase change or the end of the import goes out at once. Progress is only a
 * view of the import, so a failed broadcast is reported and never fails the job that triggered it.
 */
class BroadcastTimeDoctorImportProgress
{
    private const int THROTTLE_SECONDS = 1;

    public function __construct(private readonly int $organizationId) {}

    public function __invoke(Batch $batch): void
    {
        $this->handle($batch->id);
    }

    public function handle(string $batchId, bool $force = false): void
    {
        if (!$force && !Cache::add("time-doctor-import:{$batchId}:broadcast-throttle", true, self::THROTTLE_SECONDS)) {
            return;
        }

        rescue(fn() => $this->broadcast($batchId), report: true);
    }

    private function broadcast(string $batchId): void
    {
        $organization = Organization::query()->find($this->organizationId);

        $organization?->run(function () use ($batchId): void {
            $connection = TimeDoctorConnection::query()->first();

            if (!$connection instanceof TimeDoctorConnection || $connection->import_batch_id !== $batchId) {
                return;
            }

            $import = new TimeDoctorImportResource($connection)->resolve();

            TimeDoctorImportProgressed::dispatch($this->organizationId, [
                'state'         => $import['state'],
                'phase'         => $import['phase'],
                'progress'      => $import['progress'],
                'processedJobs' => $import['processedJobs'],
                'totalJobs'     => $import['totalJobs'],
                'failedJobs'    => $import['failedJobs'],
                'summary'       => $import['summary'],
            ]);
        });
    }
}
