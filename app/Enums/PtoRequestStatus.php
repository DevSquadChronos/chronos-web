<?php

declare(strict_types = 1);

namespace App\Enums;

enum PtoRequestStatus: string
{
    case Pending   = 'pending';
    case Approved  = 'approved';
    case Declined  = 'declined';
    case Cancelled = 'cancelled';
}
