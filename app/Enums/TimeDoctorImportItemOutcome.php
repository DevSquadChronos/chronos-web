<?php

declare(strict_types = 1);

namespace App\Enums;

enum TimeDoctorImportItemOutcome: string
{
    case Skipped = 'skipped';
    case Failed  = 'failed';
}
