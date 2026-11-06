<?php

declare(strict_types = 1);

namespace App\Enums;

enum TimeDoctorImportPhase: string
{
    case Users       = 'users';
    case Projects    = 'projects';
    case Tasks       = 'tasks';
    case Worklogs    = 'worklogs';
    case Memberships = 'memberships';
}
