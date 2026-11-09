<?php

declare(strict_types = 1);

namespace App\Enums;

enum TimeDoctorRecordOutcome
{
    case Created;
    case Updated;
    case Unchanged;

    /** Already recorded as skipped by the importer. */
    case Skipped;
}
