<?php

declare(strict_types = 1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\DeviceCheckInFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * One 15-minute slot in which a device reported to its organization.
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

    /**
     * Every UTC offset in use is a multiple of 15 minutes, so a viewer's local midnight always
     * falls on a slot boundary and no slot straddles the edge of a dashboard window.
     */
    public const int SLOT_MINUTES = 15;

    public $timestamps = false;

    /** The UTC start of the slot that holds the moment. */
    public static function slotFor(CarbonInterface $moment): CarbonImmutable
    {
        return CarbonImmutable::instance($moment)->utc()->floorMinutes(self::SLOT_MINUTES);
    }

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
