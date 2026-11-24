<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\OrganizationPermission;
use App\Support\DefaultOrganizationRoles;
use Database\Factories\RoleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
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
        return DefaultOrganizationRoles::displayName($this->name);
    }

    public static function generateUniqueSlug(string $name): string
    {
        $base = Str::slug($name);

        do {
            $slug = $base . '-' . Str::lower(Str::random(4));
        } while (static::query()->where('slug', $slug)->exists());

        return $slug;
    }

    /** @param Builder<Role> $query */
    #[Scope]
    protected function assignable(Builder $query): void
    {
        $query->whereNot('slug', DefaultOrganizationRoles::OWNER);
    }
}
