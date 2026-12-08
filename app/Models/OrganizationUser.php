<?php

declare(strict_types = 1);

namespace App\Models;

use App\Support\TargetHours\DefaultDailyTarget;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Arr;
use Override;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;
use Stancl\Tenancy\Database\TenantScope;

/**
 * @property int $organization_id
 * @property int $user_id
 * @property int $role_id
 * @property ?string $time_doctor_id
 * @property ?string $expected_weekly_hours
 * @property ?int $default_target_minutes
 * @property ?int $reports_to_user_id
 * @property ?CarbonImmutable $deactivated_at
 * @property ?CarbonImmutable $get_started_dismissed_at
 */
class OrganizationUser extends Pivot implements AuditableContract
{
    use Auditable;

    public const int MIN_TARGET_MINUTES = 60;

    public const int MAX_TARGET_MINUTES = 720;

    #[Override]
    public $incrementing = true;

    protected static function booted(): void
    {
        static::deleting(function (OrganizationUser $membership): void {
            static::query()
                ->where('organization_id', $membership->organization_id)
                ->where('reports_to_user_id', $membership->user_id)
                ->update(['reports_to_user_id' => null]);
        });
    }

    /**
     * Memberships are read across organizations, so the role is resolved past
     * the tenant scope; role_id always points at a role of this membership's organization.
     *
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class)->withoutGlobalScope(TenantScope::class);
    }

    /**
     * The Product Manager this membership reports to. Resolved past the tenant
     * scope because the referenced user is read as a plain central record;
     * reports_to_user_id always points at a member of this membership's organization.
     *
     * @return BelongsTo<User, $this>
     */
    public function reportsTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reports_to_user_id')->withoutGlobalScope(TenantScope::class);
    }

    public function roleSlug(): ?string
    {
        if ($this->relationLoaded('role')) {
            return $this->role?->slug;
        }

        return $this->role()->value('slug');
    }

    public function hasRole(string $slug): bool
    {
        return $this->roleSlug() === $slug;
    }

    public function isDeactivated(): bool
    {
        return !is_null($this->deactivated_at);
    }

    public function deactivate(): void
    {
        if ($this->isDeactivated()) {
            return;
        }

        $this->deactivated_at = now();
        $this->save();
    }

    public function reactivate(): void
    {
        if (!$this->isDeactivated()) {
            return;
        }

        $this->deactivated_at = null;
        $this->save();
    }

    public function weeklyHours(Organization $organization): float
    {
        return (float) ($this->expected_weekly_hours ?? $organization->expectedWeeklyHours());
    }

    /** The daily target this member gets from Work hours when they have no personal target. */
    public function workHoursDailyTarget(Organization $organization): int
    {
        return DefaultDailyTarget::fromWeeklyHours($this->weeklyHours($organization));
    }

    /** The daily target in force: the personal target, else the one Work hours give. */
    public function dailyTargetMinutes(Organization $organization): int
    {
        return $this->default_target_minutes ?? $this->workHoursDailyTarget($organization);
    }

    public function hasDismissedGetStarted(): bool
    {
        return !is_null($this->get_started_dismissed_at);
    }

    protected function casts(): array
    {
        return [
            'deactivated_at'           => 'datetime',
            'get_started_dismissed_at' => 'datetime',
            'expected_weekly_hours'    => 'decimal:1',
            'default_target_minutes'   => 'integer',
            'reports_to_user_id'       => 'integer',
        ];
    }

    /** @param Builder<OrganizationUser> $query */
    #[Scope]
    protected function forMember(Builder $query, Organization $organization, User $user): void
    {
        $query
            ->where($query->qualifyColumn('organization_id'), $organization->id)
            ->where($query->qualifyColumn('user_id'), $user->id);
    }

    /** @param Builder<OrganizationUser> $query */
    #[Scope]
    protected function inOrganization(Builder $query, Organization $organization): void
    {
        $query->where($query->qualifyColumn('organization_id'), $organization->id);
    }

    /**
     * Joins the member's role, which is per organization, and keeps the memberships whose role has one of the slugs.
     *
     * @param Builder<OrganizationUser> $query
     * @param string|array<int, string> $slugs
     */
    #[Scope]
    protected function withRoleSlug(Builder $query, string | array $slugs): void
    {
        $query
            ->join('roles', 'roles.id', '=', $query->qualifyColumn('role_id'))
            ->whereIn('roles.slug', Arr::wrap($slugs));
    }

    /** @param Builder<OrganizationUser> $query */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('deactivated_at'));
    }

    /** @param Builder<OrganizationUser> $query */
    #[Scope]
    protected function deactivated(Builder $query): void
    {
        $query->whereNotNull($query->qualifyColumn('deactivated_at'));
    }
}
