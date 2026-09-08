<?php

declare(strict_types = 1);

namespace App\Models;

use App\Builders\OrganizationsBuilder;
use App\Models\Traits\UsesCentralConnection;
use App\Support\DefaultOrganizationRoles;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDataColumn;
use Stancl\Tenancy\Database\Concerns\HasInternalKeys;
use Stancl\Tenancy\Database\Concerns\TenantRun;
use Stancl\Tenancy\Database\Models\Tenant;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property array<string, mixed>|null $data
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read OrganizationUser $pivot
 * @property bool|null $dashboard_get_started_dismissed Virtual attribute stored in $data via
 *   stancl/tenancy's VirtualColumn — no migration needed, see getCustomColumns()
 */
#[Fillable(['name'])]
class Organization extends Tenant implements TenantWithDatabase
{
    use HasDatabase;
    use HasDataColumn;
    use HasInternalKeys;
    use TenantRun;
    use UsesCentralConnection;
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory;

    #[\Override]
    protected $table = 'organizations';

    public function getIncrementing(): bool
    {
        return true;
    }

    /** @param QueryBuilder $query */
    public function newEloquentBuilder($query): OrganizationsBuilder
    {
        return new OrganizationsBuilder($query);
    }

    protected static function booted(): void
    {
        static::creating(function (Organization $organization) {
            $organization->slug ??= static::generateUniqueSlug($organization->name);
        });
    }

    public static function generateUniqueSlug(string $name): string
    {
        $base = Str::slug($name);

        do {
            $slug = $base . '-' . Str::lower(Str::random(4));
        } while (static::query()->where('slug', $slug)->exists());

        return $slug;
    }

    /** @return array<int, string> */
    public static function getCustomColumns(): array
    {
        return ['id', 'name', 'slug', 'created_at', 'updated_at'];
    }

    #[\Override]
    public function getTenantKeyName(): string
    {
        return 'slug';
    }

    #[\Override]
    public function getTenantKey(): string
    {
        return $this->getAttribute($this->getTenantKeyName());
    }

    public function getDatabaseName(): string
    {
        return Str::limit($this->slug, 60, '');
    }

    public function dashboardUrl(): string
    {
        return route('dashboard.index', ['organization' => $this->slug]);
    }

    /** @return BelongsToMany<User, $this, OrganizationUser, 'pivot'> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(OrganizationUser::class)
            ->withPivot('role', 'deactivated_at')
            ->withTimestamps();
    }

    /** @return HasMany<OrganizationInvitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(OrganizationInvitation::class);
    }

    /** @return HasMany<OrganizationAllowedDomain, $this> */
    public function allowedDomains(): HasMany
    {
        return $this->hasMany(OrganizationAllowedDomain::class);
    }

    public function addOwner(User $user): void
    {
        $this->users()->attach($user, ['role' => DefaultOrganizationRoles::OWNER]);
    }
}
