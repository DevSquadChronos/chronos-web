<?php

declare(strict_types = 1);

namespace App\Audit;

use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Contracts\Resolver;

class ImpersonatorResolver implements Resolver
{
    public static function resolve(Auditable $auditable): ?int
    {
        return session('impersonator');
    }
}
