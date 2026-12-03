<?php

declare(strict_types = 1);

namespace App\Enums;

enum InvitationStatus: string
{
    case Pending = 'pending';
    case Expired = 'expired';
}
