<?php

declare(strict_types = 1);

namespace App\Models;

use App\Contracts\HasOrganizationPermissions;
use App\Enums\OrganizationPermission;
use Database\Factories\RoleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 */
#[Fillable(['name', 'slug'])]
class Role extends Model implements HasOrganizationPermissions
{
    /** @use HasFactory<RoleFactory> */
    use HasFactory;

    /** @return HasMany<RolePermission, $this> */
    public function rolePermissions(): HasMany
    {
        return $this->hasMany(RolePermission::class);
    }

    public function hasPermission(OrganizationPermission $permission): bool
    {
        if (!$this->relationLoaded('rolePermissions')) {
            throw new \LogicException('Role::hasPermission() requires rolePermissions to be eager-loaded.');
        }

        return $this->rolePermissions->contains(
            fn(RolePermission $rolePermission) => $rolePermission->permission === $permission
        );
    }

    public function label(): string
    {
        return $this->name;
    }
}
