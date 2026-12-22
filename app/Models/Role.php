<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\OrganizationPermission;
use App\Models\Traits\GeneratesUniqueSlug;
use App\Support\DefaultOrganizationRoles;
use Database\Factories\RoleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $name
 * @property string $slug
 */
#[Fillable(['name', 'slug'])]
class Role extends Model
{
    use BelongsToTenant;
    use GeneratesUniqueSlug;
    /** @use HasFactory<RoleFactory> */
    use HasFactory;

    /** @return HasMany<RolePermission, $this> */
    public function rolePermissions(): HasMany
    {
        return $this->hasMany(RolePermission::class);
    }

    public function hasPermission(OrganizationPermission $permission): bool
    {
        return in_array($permission->value, $this->permissionKeys(), true);
    }

    /**
     * The Owner holds every permission, whatever rows its role has stored.
     *
     * @return array<int, string>
     */
    public function permissionKeys(): array
    {
        if ($this->slug === DefaultOrganizationRoles::OWNER) {
            return array_column(OrganizationPermission::cases(), 'value');
        }

        return $this->rolePermissions
            ->map(fn(RolePermission $rolePermission): string => $rolePermission->permission->value)
            ->values()
            ->all();
    }

    public function label(): string
    {
        return $this->name;
    }

    /** @param Builder<Role> $query */
    #[Scope]
    protected function assignable(Builder $query): void
    {
        $query->whereNot('slug', DefaultOrganizationRoles::OWNER);
    }
}
