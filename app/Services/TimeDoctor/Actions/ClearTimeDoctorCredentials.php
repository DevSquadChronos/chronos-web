<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions;

use App\Models\TimeDoctorImport;

class ClearTimeDoctorCredentials
{
    public function handle(TimeDoctorImport $import): void
    {
        $connection = $import->connection;

        if ($connection !== null && ($connection->credentialsAreStored() || $connection->token !== null)) {
            $connection->clearCredentials();
        }
    }
}
