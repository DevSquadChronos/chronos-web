<?php

declare(strict_types = 1);

namespace App\Models;

use App\Models\Traits\UsesCentralConnection;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** @property string $role */
class OrganizationUser extends Pivot
{
    use UsesCentralConnection;
}
