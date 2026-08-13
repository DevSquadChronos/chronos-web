<?php

declare(strict_types = 1);

namespace App\Models\Traits;

trait UsesCentralConnection
{
    public function initializeUsesCentralConnection(): void
    {
        $this->setConnection(config('tenancy.database.central_connection'));
    }
}
