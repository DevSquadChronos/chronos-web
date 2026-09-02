<?php

declare(strict_types = 1);

namespace App\Models;

use App\Models\Traits\UsesCentralConnection;
use Database\Factories\OrganizationAllowedDomainFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $domain
 * @property string $default_role
 * @property array<int, string>|null $custom_permissions
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'domain', 'default_role', 'custom_permissions', 'created_by'])]
class OrganizationAllowedDomain extends Model
{
    /** @use HasFactory<OrganizationAllowedDomainFactory> */
    use HasFactory;
    use UsesCentralConnection;

    protected function casts(): array
    {
        return [
            'custom_permissions' => 'array',
        ];
    }

    public static function normalize(string $domain): string
    {
        return Str::lower(trim($domain));
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @param Builder<OrganizationAllowedDomain> $query */
    #[Scope]
    protected function forOrganization(Builder $query, Organization $organization): void
    {
        $query->where('organization_id', $organization->id);
    }

    /** @param Builder<OrganizationAllowedDomain> $query */
    #[Scope]
    protected function matchingDomain(Builder $query, string $domain): void
    {
        $query->where('domain', static::normalize($domain));
    }
}
