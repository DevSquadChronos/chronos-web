<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\OrganizationPermission;
use App\Models\Traits\UsesCentralConnection;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $user_id
 * @property OrganizationPermission $permission
 * @property bool $granted
 */
#[Fillable(['organization_id', 'user_id', 'permission', 'granted'])]
class OrganizationUserPermissionOverride extends Model implements AuditableContract
{
    use Auditable;
    use UsesCentralConnection;

    protected function casts(): array
    {
        return [
            'permission' => OrganizationPermission::class,
            'granted'    => 'boolean',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
