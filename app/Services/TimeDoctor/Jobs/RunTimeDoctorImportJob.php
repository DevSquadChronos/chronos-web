<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Jobs;

use App\Enums\QueuePriority;
use App\Models\Organization;
use App\Models\TimeDoctorImport;
use App\Services\TimeDoctor\Actions\Import\FailTimeDoctorImport;
use App\Services\TimeDoctor\Actions\Import\RunTimeDoctorImportPhase;
use App\Services\TimeDoctor\Exceptions\TimeDoctorRetryableException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Runs one phase of a Time Doctor import, then queues itself for the next one. */
class RunTimeDoctorImportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    private const string UNEXPECTED_FAILURE_MESSAGE = 'The import failed unexpectedly. Please try again.';

    public int $timeout = 300;

    public int $tries = 25;

    public int $maxExceptions = 3;

    public function __construct(
        private readonly Organization $organization,
        private readonly int $importId,
    ) {
        $this->onConnection('redis-long-timeout');
        $this->onQueue(QueuePriority::LongTimeout->value);
    }

    public function handle(RunTimeDoctorImportPhase $runner): void
    {
        $import = TimeDoctorImport::query()->find($this->importId);

        if (!$import instanceof TimeDoctorImport || $import->isFinished()) {
            Log::warning('Time Doctor import skipped: missing or finished', ['import_id' => $this->importId]);

            return;
        }

        try {
            $hasMorePhases = $runner->handle($import);
        } catch (TimeDoctorRetryableException $exception) {
            $this->release($exception->retryAfter);

            return;
        }

        if ($hasMorePhases) {
            self::dispatch($this->organization, $this->importId);
        }
    }

    /**
     * Runs in the job's organization explicitly: a job that exceeds its attempts
     * is failed before QueueTenancyBootstrapper initializes tenancy for it.
     */
    public function failed(?Throwable $exception): void
    {
        $this->organization->run(function (): void {
            $import = TimeDoctorImport::query()->find($this->importId);

            if ($import instanceof TimeDoctorImport && !$import->isFinished()) {
                resolve(FailTimeDoctorImport::class)->handle($import, self::UNEXPECTED_FAILURE_MESSAGE);
            }
        });
    }
}
