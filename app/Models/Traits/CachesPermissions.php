<?php

declare(strict_types = 1);

namespace App\Models\Traits;

use DateTimeInterface;

trait CachesPermissions
{
    private function rememberUntil(): DateTimeInterface
    {
        return now()->addMinutes(5);
    }
}
