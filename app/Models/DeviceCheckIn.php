<?php

declare(strict_types = 1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\DeviceCheckInFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * One hour in which a device reported to its organization.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $device_id
 * @property CarbonImmutable $seen_at
 */
#[Fillable(['device_id', 'seen_at'])]
class DeviceCheckIn extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<DeviceCheckInFactory> */
    use HasFactory;

    public $timestamps = false;

    /** @return BelongsTo<Device, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'seen_at' => 'immutable_datetime',
        ];
    }
}
