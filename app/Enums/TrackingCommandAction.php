<?php

declare(strict_types = 1);

namespace App\Enums;

enum TrackingCommandAction: string
{
    case Start = 'start';
    case Pause = 'pause';
}
