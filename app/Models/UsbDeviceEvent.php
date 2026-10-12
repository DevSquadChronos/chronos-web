<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\UsbDeviceAction;
use Carbon\CarbonImmutable;
use Database\Factories\UsbDeviceEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $user_id
 * @property string $client_event_id
 * @property UsbDeviceAction $action
 * @property string $device_identifier
 * @property string|null $volume_name
 * @property string|null $volume_uuid
 * @property string|null $vendor
 * @property string|null $model
 * @property int|null $vendor_id
 * @property int|null $product_id
 * @property int|null $capacity_bytes
 * @property string|null $filesystem
 * @property int|null $file_snapshot_total
 * @property bool $file_snapshot_truncated
 * @property CarbonImmutable $occurred_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id',
    'client_event_id',
    'action',
    'device_identifier',
    'volume_name',
    'volume_uuid',
    'vendor',
    'model',
    'vendor_id',
    'product_id',
    'capacity_bytes',
    'filesystem',
    'file_snapshot_total',
    'file_snapshot_truncated',
    'occurred_at',
])]
class UsbDeviceEvent extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<UsbDeviceEventFactory> */
    use HasFactory;

    public const int MAX_FILE_SNAPSHOT_ENTRIES = 10_000;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<UsbVolumeFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(UsbVolumeFile::class);
    }

    /** @param Builder<UsbDeviceEvent> $query */
    #[Scope]
    protected function forMember(Builder $query, User $user): void
    {
        $query->where('user_id', $user->id)
            ->latest('occurred_at')
            ->latest('id');
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'action'                  => UsbDeviceAction::class,
            'occurred_at'             => 'immutable_datetime',
            'vendor_id'               => 'integer',
            'product_id'              => 'integer',
            'capacity_bytes'          => 'integer',
            'file_snapshot_total'     => 'integer',
            'file_snapshot_truncated' => 'boolean',
        ];
    }
}
