<?php

declare(strict_types = 1);

namespace App\Enums;

enum UsageKind: string
{
    case Application = 'application';
    case Website     = 'website';
}
