<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Connection;

use App\Models\TimeDoctorConnection;
use App\Models\TimeDoctorImport;
use App\Services\TimeDoctor\Exceptions\TimeDoctorCredentialsMissingException;

class ResolveTimeDoctorConnection
{
    /** @throws TimeDoctorCredentialsMissingException */
    public function handle(TimeDoctorImport $import): TimeDoctorConnection
    {
        $connection = $import->connection;

        if (!$connection instanceof TimeDoctorConnection || !$connection->credentialsAreStored()) {
            throw TimeDoctorCredentialsMissingException::make();
        }

        return $connection;
    }
}
