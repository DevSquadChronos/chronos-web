<?php

declare(strict_types = 1);

namespace App\Enums;

enum SecuritySortColumn: string
{
    case Time     = 'time';
    case Severity = 'severity';
    case Type     = 'type';
    case Person   = 'person';
    case Status   = 'status';
}
