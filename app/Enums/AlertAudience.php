<?php

declare(strict_types = 1);

namespace App\Enums;

enum AlertAudience: string
{
    case Everyone = 'everyone';
    case Teams    = 'teams';
    case People   = 'people';
}
