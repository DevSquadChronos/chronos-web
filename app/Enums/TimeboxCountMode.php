<?php

declare(strict_types = 1);

namespace App\Enums;

/**
 * Which tracked time counts toward a timebox.
 */
enum TimeboxCountMode: string
{
    case Today   = 'today';
    case AllTime = 'all_time';
}
