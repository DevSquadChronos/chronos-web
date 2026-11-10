<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Jobs;

use App\Enums\QueuePriority;
use App\Enums\TimeDoctorImportWindowStatus;
use App\Models\Organization;
use App\Models\TimeDoctorImport;
use App\Models\TimeDoctorImportWindow;
use App\Services\TimeDoctor\Actions\Worklogs\FailTimeDoctorWorklogWindow;
use App\Services\TimeDoctor\Actions\Worklogs\ImportTimeDoctorWorklogWindow;
use App\Services\TimeDoctor\Exceptions\TimeDoctorRetryableException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Throwable;

/** Imports one Time Doctor user's worklog for one 7-day window. */
class ImportTimeDoctorWorklogWindowJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 300;

    public int $tries = 25;

    public int $maxExceptions = 3;

    public function __construct(
        private readonly Organization $organization,
        private readonly int $importId,
        private readonly int $windowId,
    ) {
        $this->onConnection('redis-long-timeout');
        $this->onQueue(QueuePriority::LongTimeout->value);
    }

    /**
     * A resume re-queues every pending window while an older, released job for the same window may still
     * come back; only one of them may write the window at a time, the other is dropped.
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        return [
            new WithoutOverlapping("time-doctor-worklog-window:{$this->windowId}")
                ->dontRelease()
                ->expireAfter($this->timeout + 60),
        ];
    }

    public function handle(ImportTimeDoctorWorklogWindow $importWindow): void
    {
        try {
            $importWindow->handle($this->importId, $this->windowId);
        } catch (TimeDoctorRetryableException $exception) {
            $this->release($exception->retryAfter);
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
            $window = TimeDoctorImportWindow::query()->find($this->windowId);

            if ($import instanceof TimeDoctorImport && $window instanceof TimeDoctorImportWindow && $window->status === TimeDoctorImportWindowStatus::Pending) {
                resolve(FailTimeDoctorWorklogWindow::class)->handle($import, $window, __('The worklog for this week could not be imported.'));
            }
        });
    }
}
