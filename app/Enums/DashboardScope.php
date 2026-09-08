<?php

declare(strict_types = 1);

namespace App\Enums;

enum DashboardScope: string
{
    case Organization = 'organization';
    case Projects     = 'projects';
    case Self         = 'self';
}
