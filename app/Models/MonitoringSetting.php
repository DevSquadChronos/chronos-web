<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\IdleReminder;
use App\Enums\MonitoringScope;
use App\Enums\ScreenshotInterval;
use Database\Factories\MonitoringSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property MonitoringScope $scope_type
 * @property int|null $scope_id
 * @property bool|null $screenshot_capture
 * @property bool|null $blur_screenshots
 * @property ScreenshotInterval|null $screenshot_interval_minutes
 * @property IdleReminder|null $idle_reminder_minutes
 * @property bool|null $usb_monitoring
 * @property bool|null $git_remote_monitoring
 * @property bool|null $members_can_delete_screenshots
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'screenshot_capture',
    'blur_screenshots',
    'screenshot_interval_minutes',
    'idle_reminder_minutes',
    'usb_monitoring',
    'git_remote_monitoring',
    'members_can_delete_screenshots',
])]
class MonitoringSetting extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<MonitoringSettingFactory> */
    use HasFactory;

    /**
     * @return array<string, null>
     */
    public static function clearedValues(): array
    {
        return [
            'screenshot_capture'          => null,
            'blur_screenshots'            => null,
            'screenshot_interval_minutes' => null,
            'idle_reminder_minutes'       => null,
            'usb_monitoring'              => null,
            'git_remote_monitoring'       => null,
        ];
    }

    public static function forOrganization(): ?self
    {
        return static::query()
            ->where('scope_type', MonitoringScope::Organization)
            ->where('scope_id', tenant()?->getTenantKey())
            ->first();
    }

    public static function forUser(User $user): ?self
    {
        return static::query()
            ->where('scope_type', MonitoringScope::User)
            ->where('scope_id', $user->id)
            ->first();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function storeForUser(User $user, array $values): ?self
    {
        $setting = static::forUser($user);

        if (collect($values)->every(fn(mixed $value) => $value === null)) {
            $setting?->delete();

            return null;
        }

        $setting ??= new self();

        $setting->scope_type = MonitoringScope::User;
        $setting->scope_id   = $user->id;

        $setting->fill($values)->save();

        return $setting;
    }

    public static function forRole(Role $role): ?self
    {
        return static::query()
            ->where('scope_type', MonitoringScope::Role)
            ->where('scope_id', $role->id)
            ->first();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function storeForRole(Role $role, array $values): ?self
    {
        $setting = static::forRole($role);

        if (collect($values)->every(fn(mixed $value) => $value === null)) {
            $setting?->delete();

            return null;
        }

        $setting ??= new self();

        $setting->scope_type = MonitoringScope::Role;
        $setting->scope_id   = $role->id;

        $setting->fill($values)->save();

        return $setting;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function storeForOrganization(array $values): self
    {
        $setting = static::forOrganization() ?? new self();

        $setting->scope_type = MonitoringScope::Organization;
        $setting->scope_id   = (int) tenant()?->getTenantKey();

        $setting->fill($values)->save();

        return $setting;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scope_type'                     => MonitoringScope::class,
            'screenshot_capture'             => 'boolean',
            'blur_screenshots'               => 'boolean',
            'screenshot_interval_minutes'    => ScreenshotInterval::class,
            'idle_reminder_minutes'          => IdleReminder::class,
            'usb_monitoring'                 => 'boolean',
            'git_remote_monitoring'          => 'boolean',
            'members_can_delete_screenshots' => 'boolean',
        ];
    }
}
