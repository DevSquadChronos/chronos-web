<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\OrganizationPermission;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\BelongsToPrimaryModel;

/** @property OrganizationPermission $permission */
#[Fillable(['permission'])]
class RolePermission extends Model
{
    use BelongsToPrimaryModel;

    protected function casts(): array
    {
        return ['permission' => OrganizationPermission::class];
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function getRelationshipToPrimaryModel(): string
    {
        return 'role';
    }
}
