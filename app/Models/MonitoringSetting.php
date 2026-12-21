<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\IdleReminder;
use App\Enums\MonitoringScope;
use App\Enums\ScreenshotInterval;
use BackedEnum;
use Database\Factories\MonitoringSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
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
     * Settings a role or member can override, keyed by their payload name, in payload order.
     *
     * @var array{screenshotCapture: string, blurScreenshots: string, screenshotInterval: string, idleReminder: string, usbMonitoring: string, gitRemoteMonitoring: string}
     */
    public const array LAYERED_COLUMNS = [
        'screenshotCapture'   => 'screenshot_capture',
        'blurScreenshots'     => 'blur_screenshots',
        'screenshotInterval'  => 'screenshot_interval_minutes',
        'idleReminder'        => 'idle_reminder_minutes',
        'usbMonitoring'       => 'usb_monitoring',
        'gitRemoteMonitoring' => 'git_remote_monitoring',
    ];

    /**
     * @return array<string, null>
     */
    public static function clearedValues(): array
    {
        return array_fill_keys(array_values(self::LAYERED_COLUMNS), null);
    }

    /**
     * Turns resolved settings into their JSON payload: enums become their backing value.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function toPayload(array $values): array
    {
        return array_map(fn(mixed $value): mixed => $value instanceof BackedEnum ? $value->value : $value, $values);
    }

    /**
     * The JSON payload of the overridable settings only, in payload order.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public static function layeredPayload(array $settings): array
    {
        return self::toPayload(Arr::only($settings, array_keys(self::LAYERED_COLUMNS)));
    }

    /**
     * The overridable values $setting stores, keyed by payload name; every value is null without a setting.
     *
     * @return array<string, mixed>
     */
    public static function overridesPayload(?self $setting): array
    {
        return self::toPayload(array_map(fn(string $column): mixed => $setting?->getAttribute($column), self::LAYERED_COLUMNS));
    }

    public static function forOrganization(): ?self
    {
        return self::forScope(MonitoringScope::Organization, tenant()?->getTenantKey());
    }

    public static function forUser(User $user): ?self
    {
        return self::forScope(MonitoringScope::User, $user->id);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function storeForUser(User $user, array $values): ?self
    {
        return self::storeOverride(self::forUser($user), MonitoringScope::User, $user->id, $values);
    }

    public static function forRole(Role $role): ?self
    {
        return self::forScope(MonitoringScope::Role, $role->id);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function storeForRole(Role $role, array $values): ?self
    {
        return self::storeOverride(self::forRole($role), MonitoringScope::Role, $role->id, $values);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function storeForOrganization(array $values): self
    {
        return self::saveForScope(self::forOrganization() ?? new self(), MonitoringScope::Organization, (int) tenant()?->getTenantKey(), $values);
    }

    private static function forScope(MonitoringScope $scope, mixed $scopeId): ?self
    {
        return static::query()
            ->where('scope_type', $scope)
            ->where('scope_id', $scopeId)
            ->first();
    }

    /**
     * Deletes the override when every value is cleared, otherwise saves it.
     *
     * @param  array<string, mixed>  $values
     */
    private static function storeOverride(?self $setting, MonitoringScope $scope, int $scopeId, array $values): ?self
    {
        if (collect($values)->every(fn(mixed $value): bool => is_null($value))) {
            $setting?->delete();

            return null;
        }

        return self::saveForScope($setting ?? new self(), $scope, $scopeId, $values);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private static function saveForScope(self $setting, MonitoringScope $scope, int $scopeId, array $values): self
    {
        $setting->scope_type = $scope;
        $setting->scope_id   = $scopeId;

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
