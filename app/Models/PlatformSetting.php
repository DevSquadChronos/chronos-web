<?php

declare(strict_types = 1);

namespace App\Models;

use Database\Factories\PlatformSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Settings that hold one value for the whole platform, never per organization.
 *
 * The platform has at most one row. Until it exists the defaults below apply, and
 * no row is written until a value actually changes.
 *
 * @property int $id
 * @property bool $allow_organization_creation
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['allow_organization_creation'])]
class PlatformSetting extends Model
{
    /** @use HasFactory<PlatformSettingFactory> */
    use HasFactory;

    /**
     * Defaults for a platform without a saved row (kept in sync with the migration).
     *
     * @var array<string, bool>
     */
    protected $attributes = [
        'allow_organization_creation' => true,
    ];

    /**
     * The platform's settings row, or an unsaved one holding the defaults.
     */
    public static function current(): self
    {
        return static::query()->oldest('id')->firstOrNew();
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'allow_organization_creation' => 'boolean',
        ];
    }
}
