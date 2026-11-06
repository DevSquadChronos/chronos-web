<?php

declare(strict_types = 1);

namespace App\Enums;

enum TimeDoctorImportStatus: string
{
    case Pending               = 'pending';
    case Running               = 'running';
    case Completed             = 'completed';
    case CompletedWithFailures = 'completed_with_failures';
    case Failed                = 'failed';

    public function isFinished(): bool
    {
        return match ($this) {
            self::Completed, self::CompletedWithFailures, self::Failed => true,
            default                                                    => false,
        };
    }
}
