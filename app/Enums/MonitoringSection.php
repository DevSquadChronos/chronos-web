<?php

declare(strict_types = 1);

namespace App\Enums;

enum MonitoringSection: string
{
    case Organization = 'organization';
    case Role         = 'role';
    case Person       = 'person';
}
