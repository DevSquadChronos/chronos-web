<?php

declare(strict_types = 1);

namespace App\Features;

use App\Models\Organization;

class ProductManagerReportingLine
{
    public function resolve(Organization $organization): bool
    {
        return false;
    }
}
