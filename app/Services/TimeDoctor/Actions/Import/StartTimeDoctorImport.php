<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Import;

use App\Enums\QueuePriority;
use App\Models\Organization;
use App\Models\TimeDoctorConnection;
use App\Models\User;
use App\Services\TimeDoctor\Actions\Connection\EnsureFreshTimeDoctorToken;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorImportRejected;
use App\Services\TimeDoctor\Jobs\ImportTimeDoctorUsers;
use Carbon\CarbonInterface;
use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

class StartTimeDoctorImport
{
    public function __construct(private readonly EnsureFreshTimeDoctorToken $ensureToken) {}

    /**
     * Logs in once, so the steps only read the stored token, and queues the import as one batch. The connection row is
     * unique per organization, so locking it serializes concurrent starts.
     *
     * @throws TimeDoctorImportRejected|TimeDoctorException
     */
    public function handle(User $user, ?CarbonInterface $startDate): Batch
    {
        /** @var Organization $organization */
        $organization = tenant();

        return DB::transaction(function () use ($organization, $user, $startDate): Batch {
            $connection = TimeDoctorConnection::query()->lockForUpdate()->first();

            if (!$connection instanceof TimeDoctorConnection) {
                throw TimeDoctorImportRejected::notConnected();
            }

            if (!$connection->credentialsAreStored()) {
                throw TimeDoctorImportRejected::credentialsMissing();
            }

            if ($connection->importIsRunning()) {
                throw TimeDoctorImportRejected::alreadyRunning();
            }

            $this->ensureToken->handle($connection, forceLogin: true);

            $connection->update([
                'import_started_by_user_id' => $user->id,
                'import_start_date'         => $startDate?->toDateString(),
                'import_summary'            => null,
            ]);

            $batch = $this->queueBatch($organization);

            $connection->update(['import_batch_id' => $batch->id]);

            return $batch;
        });
    }

    /** One batch per import: its first step adds the rest, and the batch `finally` saves the summary. */
    public function queueBatch(Organization $organization): Batch
    {
        return Bus::batch([new ImportTimeDoctorUsers($organization)])
            ->name('Time Doctor import')
            ->allowFailures()
            ->onQueue(QueuePriority::LongTimeout->value)
            ->progress(new BroadcastTimeDoctorImportProgress($organization->id))
            ->finally(new FinishTimeDoctorImport($organization->id))
            ->dispatch();
    }
}
