<?php

declare(strict_types = 1);

namespace App\Models;

use Database\Factories\UsbVolumeFileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;
use Stancl\Tenancy\Database\Concerns\BelongsToPrimaryModel;

/**
 * @property int $id
 * @property int $usb_device_event_id
 * @property string $parent_path
 * @property string $name
 * @property bool $is_directory
 * @property int|null $size_bytes
 * @property string $path_hash
 */
#[Fillable(['usb_device_event_id', 'parent_path', 'name', 'is_directory', 'size_bytes', 'path_hash'])]
class UsbVolumeFile extends Model
{
    use BelongsToPrimaryModel;
    /** @use HasFactory<UsbVolumeFileFactory> */
    use HasFactory;

    #[Override]
    public $timestamps = false;

    public static function pathHash(string $parentPath, string $name): string
    {
        return hash('sha256', $parentPath . "\0" . $name);
    }

    /** @return BelongsTo<UsbDeviceEvent, $this> */
    public function usbDeviceEvent(): BelongsTo
    {
        return $this->belongsTo(UsbDeviceEvent::class);
    }

    public function getRelationshipToPrimaryModel(): string
    {
        return 'usbDeviceEvent';
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'is_directory' => 'boolean',
            'size_bytes'   => 'integer',
        ];
    }
}
