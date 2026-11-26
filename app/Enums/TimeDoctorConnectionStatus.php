<?php

declare(strict_types = 1);

namespace App\Enums;

enum TimeDoctorConnectionStatus: string
{
    case Connected          = 'connected';
    case CredentialsCleared = 'credentials_cleared';
}
