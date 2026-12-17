<?php

declare(strict_types = 1);

namespace App\Models;

use Database\Factories\DeviceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * A computer running the desktop app for one member of one organization.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $user_id
 * @property string $identifier
 * @property string|null $computer_name
 * @property string|null $app_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'identifier', 'computer_name', 'app_version'])]
class Device extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<DeviceFactory> */
    use HasFactory;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<DeviceCheckIn, $this> */
    public function checkIns(): HasMany
    {
        return $this->hasMany(DeviceCheckIn::class);
    }

    /**
     * Devices of the given people who are still active members of the organization.
     *
     * @param Builder<Device> $query
     * @param list<int> $userIds
     */
    #[Scope]
    protected function ofActiveMembers(Builder $query, Organization $organization, array $userIds): void
    {
        $query->whereIn('devices.user_id', $userIds)
            ->whereExists(fn(QueryBuilder $memberships) => $memberships->selectRaw('1')
                ->from('organization_user')
                ->whereColumn('organization_user.user_id', 'devices.user_id')
                ->where('organization_user.organization_id', $organization->id)
                ->whereNull('organization_user.deactivated_at'));
    }
}
