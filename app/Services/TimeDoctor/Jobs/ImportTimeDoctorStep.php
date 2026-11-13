<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Jobs;

use App\Enums\QueuePriority;
use App\Enums\TimeDoctorImportEntity;
use App\Models\Organization;
use App\Models\TimeDoctorConnection;
use App\Services\TimeDoctor\Actions\Connection\EnsureFreshTimeDoctorToken;
use App\Services\TimeDoctor\Actions\Import\BroadcastTimeDoctorImportProgress;
use App\Services\TimeDoctor\Actions\Import\FinishTimeDoctorImport;
use App\Services\TimeDoctor\Actions\Import\TimeDoctorImportReport;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\SkipIfBatchCancelled;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * One step of a Time Doctor import batch. Each step adds the next one to the same batch once it has succeeded, so a
 * failed step ends the chain without leaving queued jobs that would keep the batch from finishing.
 * A failing step is retried with a backoff, then recorded by `failed()` and the batch goes on.
 */
abstract class ImportTimeDoctorStep implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /** Queued after commit: the batch is created inside the start transaction, and a worker must see its row. */
    public function __construct(protected readonly Organization $organization)
    {
        $this->onQueue(QueuePriority::LongTimeout->value);
        $this->afterCommit();
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300];
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new SkipIfBatchCancelled()];
    }

    public function failed(?Throwable $exception): void
    {
        $this->report()->fail($this->failedEntity(), $this->failedExternalId(), $this->failureReason($exception), $this->failureContext());

        FinishTimeDoctorImport::whenOver($this->batch(), $this->organization->id);
    }

    abstract protected function failedEntity(): TimeDoctorImportEntity;

    protected function failedExternalId(): string
    {
        return '';
    }

    /** @return array<string, mixed> */
    protected function failureContext(): array
    {
        return [];
    }

    protected function failureReason(?Throwable $exception): string
    {
        return $exception instanceof TimeDoctorException ? $exception->getMessage() : $this->unexpectedFailureReason();
    }

    protected function unexpectedFailureReason(): string
    {
        return __('The import failed unexpectedly. Please try again.');
    }

    /** Notes which entity the import is on and tells the page right away, instead of when this step ends. */
    protected function working(TimeDoctorImportEntity $entity): void
    {
        $this->report()->working($entity);

        new BroadcastTimeDoctorImportProgress($this->organization->id)->handle((string) $this->batchId, force: true);
    }

    protected function report(): TimeDoctorImportReport
    {
        return new TimeDoctorImportReport((string) $this->batchId);
    }

    /** Logs in again only on a retry, so the first attempt uses the token stored by the start action. */
    protected function tokenFor(TimeDoctorConnection $connection, EnsureFreshTimeDoctorToken $ensureToken): string
    {
        return $ensureToken->handle($connection, forceLogin: $this->attempts() > 1);
    }
}
