<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\OrganizationPermission;
use Database\Factories\RoleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property bool $is_invite_only
 */
#[Fillable(['name', 'slug', 'is_invite_only'])]
class Role extends Model
{
    /** @use HasFactory<RoleFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_invite_only' => 'boolean',
        ];
    }

    /** @return HasMany<RolePermission, $this> */
    public function rolePermissions(): HasMany
    {
        return $this->hasMany(RolePermission::class);
    }

    /** @param Builder<Role> $query */
    #[Scope]
    protected function reusable(Builder $query): void
    {
        $query->where('is_invite_only', false);
    }

    public function hasPermission(OrganizationPermission $permission): bool
    {
        return $this->rolePermissions->contains(
            fn(RolePermission $rolePermission) => $rolePermission->permission === $permission
        );
    }

    public function label(): string
    {
        return $this->name;
    }

    public static function generateUniqueSlug(string $name): string
    {
        $base = Str::slug($name);

        do {
            $slug = $base . '-' . Str::lower(Str::random(4));
        } while (static::query()->where('slug', $slug)->exists());

        return $slug;
    }
}
