<?php

declare(strict_types = 1);

namespace App\Models;

use App\Actions\Users\GenerateAvatarUrl;
use App\Builders\UsersBuilder;
use App\Enums\Language;
use App\Models\Traits\HandleOrganizationPermissions;
use App\Models\Traits\HandlePermissions;
use App\Support\DefaultOrganizationRoles;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Support\Stringable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property int|null $current_organization_id
 * @property string $name
 * @property string $email
 * @property string|null $google_id
 * @property string|null $avatar
 * @property string|null $avatar_path
 * @property Carbon|null $email_verified_at
 * @property string|null $timezone
 * @property Language $language
 * @property string|null $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read OrganizationUser $pivot
 */
#[Fillable(['name', 'email', 'password', 'google_id', 'avatar', 'current_organization_id', 'email_verified_at', 'timezone', 'language'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'avatar_path'])]
class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail
{
    use HandleOrganizationPermissions;
    use HandlePermissions;
    use HasApiTokens;
    /** @use HasFactory<UserFactory> */
    use HasFactory;
    use Notifiable;
    use TwoFactorAuthenticatable;

    /** @var array<string, mixed> */
    #[\Override]
    protected $attributes = [
        'language' => 'en',
    ];

    /**
     * The user's own timezone, or the organization's when none is stored.
     */
    public function resolvedTimezone(): string
    {
        return !is_null($this->timezone) && in_array($this->timezone, timezone_identifiers_list(), true)
            ? $this->timezone
            : tenant()->resolvedTimezone();
    }

    public function firstName(): string
    {
        return Str::of($this->name)->trim()->before(' ')->toString();
    }

    /** @return BelongsToMany<Organization, $this, OrganizationUser, 'pivot'> */
    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class)
            ->using(OrganizationUser::class)
            ->withPivot('role_id', 'deactivated_at')
            ->withTimestamps();
    }

    /**
     * Organizations where this user's membership has not been deactivated.
     *
     * @return BelongsToMany<Organization, $this, OrganizationUser, 'pivot'>
     */
    public function activeOrganizations(): BelongsToMany
    {
        return $this->organizations()->wherePivotNull('deactivated_at');
    }

    /** @return HasOne<SigningKey, $this> */
    public function signingKey(): HasOne
    {
        return $this->hasOne(SigningKey::class);
    }

    /** @return HasOne<MemberPreference, $this> */
    public function preferences(): HasOne
    {
        return $this->hasOne(MemberPreference::class);
    }

    /** @return HasOne<GoogleCalendarConnection, $this> */
    public function googleCalendarConnection(): HasOne
    {
        return $this->hasOne(GoogleCalendarConnection::class);
    }

    /** @return BelongsTo<Organization, $this> */
    public function currentOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function emailDomain(): string
    {
        return Str::lower(Str::after($this->email, '@'));
    }

    public function isMemberOf(Organization $organization): bool
    {
        return $this->activeOrganizations()
            ->whereKey($organization)
            ->exists();
    }

    public function isDeactivatedIn(Organization $organization): bool
    {
        return $this->organizations()
            ->wherePivotNotNull('deactivated_at')
            ->whereKey($organization)
            ->exists();
    }

    public function hasDeactivatedMembership(): bool
    {
        return $this->organizations()
            ->wherePivotNotNull('deactivated_at')
            ->exists();
    }

    public function firstActiveOrganization(): ?Organization
    {
        /** @var Organization|null */
        return $this->activeOrganizations()
            ->orderBy('name')
            ->first();
    }

    /**
     * The organizations this user owns. Roles are per organization, so the owner
     * role is matched by slug through the roles table.
     *
     * @return BelongsToMany<Organization, $this, OrganizationUser, 'pivot'>
     */
    public function ownedOrganizations(): BelongsToMany
    {
        return $this->organizations()
            ->join('roles', 'roles.id', '=', 'organization_user.role_id')
            ->where('roles.slug', DefaultOrganizationRoles::OWNER);
    }

    /**
     * @return BelongsToMany<Organization, $this, OrganizationUser, 'pivot'>
     */
    public function ownedOrganizationsRequiringTransfer(): BelongsToMany
    {
        return $this->ownedOrganizations()
            ->wherePivotNull('deactivated_at')
            ->whereExists(fn(QueryBuilder $query) => $query
                ->from('organization_user as other_members')
                ->whereColumn('other_members.organization_id', 'organizations.id')
                ->where('other_members.user_id', '!=', $this->id)
                ->whereNull('other_members.deactivated_at'));
    }

    public function isOwnerOf(Organization $organization): bool
    {
        return $this->organizationRoleSlug($organization) === DefaultOrganizationRoles::OWNER;
    }

    /** @return array<int, int> */
    public function visibleProjectsIn(Organization $organization): array
    {
        return ProjectUser::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $this->id)
            ->pluck('project_id')
            ->all();
    }

    /**
     * The icon to display: the signed URL of an uploaded file when there is one,
     * otherwise the Google photo URL stored by the Google sign-in.
     *
     * @return Attribute<string|null, never>
     */
    protected function avatar(): Attribute
    {
        return Attribute::get(
            fn(?string $googleUrl, array $attributes): ?string => isset($attributes['avatar_path'])
                ? app(GenerateAvatarUrl::class)->handle($attributes['avatar_path'])
                : $googleUrl
        );
    }

    /**
     * The saved language, reading a value outside the supported languages as the default one
     * so a stale stored value never breaks a page.
     *
     * @return Attribute<Language, Language|string>
     */
    protected function language(): Attribute
    {
        return Attribute::make(
            get: fn(?string $value): Language => Language::tryFrom((string) $value) ?? Language::default(),
            set: fn(Language | string $value): string => $value instanceof Language ? $value->value : $value,
        );
    }

    public function preferredLocale(): string
    {
        return $this->language->value;
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
        ];
    }

    /** @param QueryBuilder $query */
    public function newEloquentBuilder($query): UsersBuilder
    {
        return new UsersBuilder($query);
    }

    /** @param Builder<User> $query */
    #[Scope]
    protected function search(Builder $query, Stringable | string | null $search): void
    {
        $query->when(
            $search,
            fn(Builder $query, Stringable | string $search) => $query
                ->whereAny(['name', 'email'], 'like', '%' . $search . '%')
        );
    }
}
