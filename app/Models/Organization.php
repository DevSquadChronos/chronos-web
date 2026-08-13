<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\OrganizationRole;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDataColumn;
use Stancl\Tenancy\Database\Concerns\HasInternalKeys;
use Stancl\Tenancy\Database\Concerns\TenantRun;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property array<string, mixed>|null $data
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read OrganizationUser $pivot
 */
#[Fillable(['name'])]
class Organization extends Model implements TenantWithDatabase
{
    use HasDatabase;
    use HasDataColumn;
    use HasInternalKeys;
    use TenantRun;
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (Organization $organization) {
            $organization->slug ??= static::generateUniqueSlug($organization->name);
        });
    }

    public static function generateUniqueSlug(string $name): string
    {
        $base   = Str::slug($name);
        $slug   = $base;
        $suffix = 2;

        while (static::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }

    /** @return array<int, string> */
    public static function getCustomColumns(): array
    {
        return ['id', 'name', 'slug', 'created_at', 'updated_at'];
    }

    public function getTenantKeyName(): string
    {
        return 'slug';
    }

    public function getTenantKey()
    {
        return $this->getAttribute($this->getTenantKeyName());
    }

    public function getDatabaseName(): string
    {
        return 'tenant_' . $this->getKey();
    }

    /** @return BelongsToMany<User, $this, OrganizationUser, 'pivot'> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(OrganizationUser::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    public function addOwner(User $user): void
    {
        $this->users()->attach($user, ['role' => OrganizationRole::Owner->value]);
    }
}
