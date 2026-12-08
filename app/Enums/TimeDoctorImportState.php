<?php

declare(strict_types = 1);

namespace App\Enums;

enum TimeDoctorImportState: string
{
    case Running              = 'running';
    case Finished             = 'finished';
    case FinishedWithFailures = 'finished_with_failures';
}
