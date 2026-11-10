<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Connection;

use App\Enums\TimeDoctorImportStatus;
use App\Models\TimeDoctorConnection;
use App\Models\TimeDoctorImport;
use App\Services\TimeDoctor\Exceptions\TimeDoctorImportRejected;

class LockTimeDoctorConnectionForImport
{
    /**
     * The connection row is unique per organization, so locking it serializes concurrent starts.
     * Call inside a transaction.
     *
     * @throws TimeDoctorImportRejected
     */
    public function handle(): TimeDoctorConnection
    {
        $connection = TimeDoctorConnection::query()->lockForUpdate()->first();

        if (!$connection instanceof TimeDoctorConnection) {
            throw TimeDoctorImportRejected::notConnected();
        }

        if (!$connection->credentialsAreStored()) {
            throw TimeDoctorImportRejected::credentialsMissing();
        }

        $active = TimeDoctorImport::query()
            ->whereIn('status', [TimeDoctorImportStatus::Pending->value, TimeDoctorImportStatus::Running->value])
            ->exists();

        if ($active) {
            throw TimeDoctorImportRejected::alreadyRunning();
        }

        return $connection;
    }
}
