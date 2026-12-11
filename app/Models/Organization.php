<?php

declare(strict_types = 1);

namespace App\Models;

use App\Builders\OrganizationsBuilder;
use App\Models\Traits\GeneratesUniqueSlug;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Override;
use Stancl\Tenancy\Database\Concerns\HasDataColumn;
use Stancl\Tenancy\Database\Concerns\HasInternalKeys;
use Stancl\Tenancy\Database\Concerns\HasScopedValidationRules;
use Stancl\Tenancy\Database\Concerns\TenantRun;
use Stancl\Tenancy\Database\Models\Tenant;
use Stancl\Tenancy\Database\TenantScope;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string $timezone
 * @property string $expected_weekly_hours
 * @property CarbonInterface|null $two_factor_required_at
 * @property bool $pto_requests_enabled
 * @property ?string $time_off_allowance_hours
 * @property CarbonImmutable|null $activity_summarized_until
 * @property array<string, mixed>|null $data
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read OrganizationUser $pivot
 */
#[Fillable(['name', 'expected_weekly_hours', 'timezone'])]
class Organization extends Tenant
{
    use GeneratesUniqueSlug;
    use HasDataColumn;
    use HasInternalKeys;
    use HasScopedValidationRules;
    use TenantRun;
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory;

    #[Override]
    protected $table = 'organizations';

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = [
        'pto_requests_enabled' => true,
    ];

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
        static::creating(function (Organization $organization): void {
            $organization->slug ??= static::generateUniqueSlug($organization->name);
        });
    }

    /** @return array<int, string> */
    public static function getCustomColumns(): array
    {
        return ['id', 'name', 'slug', 'timezone', 'expected_weekly_hours', 'two_factor_required_at', 'pto_requests_enabled', 'time_off_allowance_hours', 'activity_summarized_until', 'created_at', 'updated_at'];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'two_factor_required_at'    => 'datetime',
            'pto_requests_enabled'      => 'boolean',
            'time_off_allowance_hours'  => 'decimal:2',
            'activity_summarized_until' => 'immutable_datetime',
        ];
    }

    public function expectedWeeklyHours(): float
    {
        return (float) $this->expected_weekly_hours;
    }

    /**
     * The organization's IANA timezone: the single source of truth for how its
     * dates and hours are displayed and grouped. Falls back to UTC when the
     * stored value is not a valid identifier.
     */
    public function resolvedTimezone(): string
    {
        return in_array($this->timezone, timezone_identifiers_list(), true) ? $this->timezone : 'UTC';
    }

    public function requiresTwoFactor(): bool
    {
        return !is_null($this->two_factor_required_at);
    }

    public function allowsPtoRequests(): bool
    {
        return $this->pto_requests_enabled;
    }

    /** Yearly time off per member in seconds, null when the organization sets no allowance. */
    public function timeOffAllowanceSeconds(): ?int
    {
        return $this->time_off_allowance_hours === null
            ? null
            : (int) round((float) $this->time_off_allowance_hours * 3600);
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
            ->withPivot('role_id', 'deactivated_at', 'expected_weekly_hours')
            ->withTimestamps();
    }

    /**
     * Members whose membership in this organization has not been deactivated.
     *
     * @return BelongsToMany<User, $this, OrganizationUser, 'pivot'>
     */
    public function activeUsers(): BelongsToMany
    {
        return $this->users()->wherePivotNull('deactivated_at');
    }

    /** @return HasMany<OrganizationInvitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(OrganizationInvitation::class)->withoutGlobalScope(TenantScope::class);
    }

    /** @return HasMany<OrganizationAllowedDomain, $this> */
    public function allowedDomains(): HasMany
    {
        return $this->hasMany(OrganizationAllowedDomain::class)->withoutGlobalScope(TenantScope::class);
    }

    /** @return HasOne<TimeDoctorConnection, $this> */
    public function timeDoctorConnection(): HasOne
    {
        return $this->hasOne(TimeDoctorConnection::class)->withoutGlobalScope(TenantScope::class);
    }

    /** @return HasMany<Role, $this> */
    public function roles(): HasMany
    {
        return $this->hasMany(Role::class)->withoutGlobalScope(TenantScope::class);
    }

    /**
     * The id of this organization's role with the given slug. Reads past the
     * tenant scope on purpose, since the organization may not be the current one.
     */
    public function roleIdFor(string $slug): int
    {
        return (int) $this->roles()->where('slug', $slug)->valueOrFail('id');
    }

    public function addOwner(User $user): void
    {
        $this->users()->attach($user, ['role_id' => $this->roleIdFor(DefaultOrganizationRoles::OWNER)]);
    }
}
