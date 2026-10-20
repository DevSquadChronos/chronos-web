<?php

declare(strict_types = 1);

namespace App\Enums;

enum QueuePriority: string
{
    case LowPriority         = 'low-priority';
    case GeneralNotification = 'general-notification';
    case UrgentNotification  = 'urgent-notification';
    case LongTimeout         = 'long-timeout';
    case Audits              = 'audits';
    case Logs                = 'logs';
    case Tracking            = 'tracking';
}
