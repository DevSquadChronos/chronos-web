<?php

declare(strict_types = 1);

namespace App\Enums;

enum TrackingSubmissionType: string
{
    case Session    = 'session';
    case Activity   = 'activity';
    case Screenshot = 'screenshot';
    case TimeReport = 'time_report';
    case AppUsage   = 'app_usage';
}
