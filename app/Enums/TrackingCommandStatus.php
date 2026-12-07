<?php

declare(strict_types = 1);

namespace App\Enums;

/**
 * Pending until a desktop app claims the command, Claimed while it runs it,
 * Completed once it reports the outcome. Expired when no desktop app claimed
 * it in time, so a desktop app opened later never runs it. Undelivered when
 * the command could not be sent to the desktop app at all.
 */
enum TrackingCommandStatus: string
{
    case Pending     = 'pending';
    case Claimed     = 'claimed';
    case Completed   = 'completed';
    case Expired     = 'expired';
    case Undelivered = 'undelivered';
}
