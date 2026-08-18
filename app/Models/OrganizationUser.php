<?php

declare(strict_types = 1);

namespace App\Models;

use App\Models\Traits\UsesCentralConnection;
use Illuminate\Database\Eloquent\Relations\Pivot;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/** @property string $role */
class OrganizationUser extends Pivot implements AuditableContract
{
    use Auditable;
    use UsesCentralConnection;

    #[\Override]
    public $incrementing = true;
}
