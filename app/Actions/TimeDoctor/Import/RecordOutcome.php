<?php

declare(strict_types = 1);

namespace App\Actions\TimeDoctor\Import;

enum RecordOutcome
{
    case Created;
    case Updated;
    case Unchanged;

    /** Already recorded as skipped by the importer. */
    case Skipped;
}
