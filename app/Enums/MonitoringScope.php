<?php

declare(strict_types = 1);

namespace App\Enums;

enum MonitoringScope: string
{
    case Organization = 'organization';
    case Role         = 'role';
    case User         = 'user';
}
