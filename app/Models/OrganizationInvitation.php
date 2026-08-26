<?php

declare(strict_types = 1);

namespace App\Models;

use App\Builders\OrganizationInvitationsBuilder;
use App\Models\Traits\UsesCentralConnection;
use Database\Factories\OrganizationInvitationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $email
 * @property string $role
 * @property array<int, string>|null $custom_permissions
 * @property int $invited_by
 * @property string $token
 * @property Carbon $expires_at
 * @property Carbon|null $accepted_at
 * @property Carbon|null $last_sent_at
 */
#[Fillable(['organization_id', 'email', 'role', 'custom_permissions', 'invited_by', 'token', 'expires_at', 'accepted_at', 'last_sent_at'])]
class OrganizationInvitation extends Model
{
    use UsesCentralConnection;
    /** @use HasFactory<OrganizationInvitationFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'custom_permissions' => 'array',
            'expires_at'         => 'datetime',
            'accepted_at'        => 'datetime',
            'last_sent_at'       => 'datetime',
        ];
    }

    /** @param QueryBuilder $query */
    public function newEloquentBuilder($query): OrganizationInvitationsBuilder
    {
        return new OrganizationInvitationsBuilder($query);
    }

    public static function generateToken(): string
    {
        return Str::random(64);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isAccepted(): bool
    {
        return $this->accepted_at !== null;
    }

    public function isPending(): bool
    {
        return !$this->isAccepted() && !$this->isExpired();
    }

    public function canBeResent(): bool
    {
        return $this->last_sent_at === null || $this->last_sent_at->addSeconds(60)->isPast();
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<User, $this> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }
}
