<?php

declare(strict_types = 1);

namespace App\Models;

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
class Role extends Model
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
        return $this->rolePermissions->contains(
            fn(RolePermission $rolePermission) => $rolePermission->permission === $permission
        );
    }

    /** @return array<int, string> */
    public function permissionKeys(): array
    {
        return $this->rolePermissions
            ->map(fn(RolePermission $rolePermission) => $rolePermission->permission->value)
            ->values()
            ->all();
    }

    public function label(): string
    {
        return $this->name;
    }
}
