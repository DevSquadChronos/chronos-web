<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Connection;

use App\Services\TimeDoctor\DTO\TimeDoctorPendingConnection;
use Illuminate\Contracts\Session\Session;

class ForgetPendingTimeDoctorConnection
{
    public function handle(Session $session): void
    {
        $session->forget(TimeDoctorPendingConnection::SESSION_KEY);
    }
}
