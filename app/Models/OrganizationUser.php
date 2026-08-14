<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\OrganizationRole;
use App\Models\Traits\UsesCentralConnection;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** @property OrganizationRole $role */
class OrganizationUser extends Pivot
{
    use UsesCentralConnection;

    protected function casts(): array
    {
        return ['role' => OrganizationRole::class];
    }
}
