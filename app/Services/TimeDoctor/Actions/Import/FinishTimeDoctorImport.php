<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Import;

use App\Models\Organization;
use App\Models\TimeDoctorConnection;
use Illuminate\Bus\Batch;

/**
 * Batch `finally` callback: saves the report on the connection, whether the jobs succeeded or not. The report
 * stays in the cache (it expires on its own) because a job's `failed()` hook runs after this callback and saves again.
 * A connection that was removed, or reconnected since, no longer owns the batch and is left alone.
 * Each save is announced to the integration page, which then loads the final lists.
 */
class FinishTimeDoctorImport
{
    public function __construct(private readonly int $organizationId) {}

    public function __invoke(Batch $batch): void
    {
        $report = new TimeDoctorImportReport($batch->id);

        Organization::query()->findOrFail($this->organizationId)->run(function () use ($batch, $report): void {
            $connection = TimeDoctorConnection::query()->first();

            if (!$connection instanceof TimeDoctorConnection || $connection->import_batch_id !== $batch->id) {
                return;
            }

            $connection->update([
                'import_summary' => [
                    ...$report->snapshot(),
                    'failedJobs' => $batch->failedJobs,
                    'finishedAt' => now()->toIso8601ZuluString('millisecond'),
                    'notes'      => [
                        __('Imported members have the Developer role. The Admin Dashboard only counts Developer-role hours until an admin changes their roles.'),
                    ],
                ],
            ]);
        });

        new BroadcastTimeDoctorImportProgress($this->organizationId)->handle($batch->id, force: true);
    }

    /** Saves the report again once a failed job has added itself to it and no job is left to run. */
    public static function whenOver(?Batch $batch, int $organizationId): void
    {
        if ($batch instanceof Batch && $batch->pendingJobs <= $batch->failedJobs) {
            new self($organizationId)($batch);
        }
    }
}
