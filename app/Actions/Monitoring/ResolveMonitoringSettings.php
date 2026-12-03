<?php

declare(strict_types = 1);

namespace App\Actions\Monitoring;

use App\Enums\IdleReminder;
use App\Enums\MonitoringLayer;
use App\Enums\MonitoringScope;
use App\Enums\ScreenshotInterval;
use App\Models\MonitoringSetting;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ResolveMonitoringSettings
{
    /** @var Collection<string, MonitoringSetting>|null */
    private ?Collection $preloaded = null;

    /** @var array<int, int>|null */
    private ?array $preloadedUserIds = null;

    /**
     * Loads the organization and role rows plus the given members' rows in one
     * query so resolving many roles and members does not query once per lookup.
     * Members outside $userIds are still resolved, with a query of their own.
     *
     * @param  array<int, int>|null  $userIds  null preloads every member row
     */
    public function preload(?array $userIds = null): static
    {
        $this->preloadedUserIds = $userIds;
        $this->preloaded        = MonitoringSetting::query()
            ->when(!is_null($userIds), fn(Builder $query) => $query->where(
                fn(Builder $query) => $query
                    ->where('scope_type', '!=', MonitoringScope::User)
                    ->orWhere(fn(Builder $query) => $query
                        ->where('scope_type', MonitoringScope::User)
                        ->whereIn('scope_id', $userIds)),
            ))
            ->get()
            ->keyBy(fn(MonitoringSetting $setting): string => self::scopeKey($setting->scope_type, $setting->scope_id));

        return $this;
    }

    public function overrideForRole(Role $role): ?MonitoringSetting
    {
        return $this->preloaded instanceof Collection
            ? $this->preloaded->get(self::scopeKey(MonitoringScope::Role, $role->id))
            : MonitoringSetting::forRole($role);
    }

    public function overrideForUser(User $user): ?MonitoringSetting
    {
        if ($this->preloaded instanceof Collection && (is_null($this->preloadedUserIds) || in_array($user->id, $this->preloadedUserIds, true))) {
            return $this->preloaded->get(self::scopeKey(MonitoringScope::User, $user->id));
        }

        return MonitoringSetting::forUser($user);
    }

    private function organizationSetting(): ?MonitoringSetting
    {
        return $this->preloaded instanceof Collection
            ? $this->preloaded->get(self::scopeKey(MonitoringScope::Organization, tenant()?->getTenantKey()))
            : MonitoringSetting::forOrganization();
    }

    /**
     * @return array{screenshotCapture: bool, blurScreenshots: bool, screenshotInterval: ScreenshotInterval, idleReminder: IdleReminder, usbMonitoring: bool, gitRemoteMonitoring: bool, membersCanDeleteScreenshots: bool}
     */
    public static function defaults(): array
    {
        return [
            'screenshotCapture'           => true,
            'blurScreenshots'             => false,
            'screenshotInterval'          => ScreenshotInterval::TenMinutes,
            'idleReminder'                => IdleReminder::FiveMinutes,
            'usbMonitoring'               => true,
            'gitRemoteMonitoring'         => true,
            'membersCanDeleteScreenshots' => false,
        ];
    }

    /**
     * @return array{screenshotCapture: bool, blurScreenshots: bool, screenshotInterval: ScreenshotInterval, idleReminder: IdleReminder, usbMonitoring: bool, gitRemoteMonitoring: bool, membersCanDeleteScreenshots: bool}
     */
    public function handle(?Role $role = null, ?User $user = null): array
    {
        $defaults     = self::defaults();
        $organization = $this->organizationSetting();
        $roleSetting  = $role instanceof Role ? $this->overrideForRole($role) : null;
        $userSetting  = $user instanceof User ? $this->overrideForUser($user) : null;

        $resolved = [];

        foreach (MonitoringSetting::LAYERED_COLUMNS as $key => $column) {
            $resolved[$key] = $userSetting?->getAttribute($column)
                ?? $roleSetting?->getAttribute($column)
                ?? $organization?->getAttribute($column)
                ?? $defaults[$key];
        }

        $resolved['membersCanDeleteScreenshots'] = $organization->members_can_delete_screenshots
            ?? $defaults['membersCanDeleteScreenshots'];

        /** @var array{screenshotCapture: bool, blurScreenshots: bool, screenshotInterval: ScreenshotInterval, idleReminder: IdleReminder, usbMonitoring: bool, gitRemoteMonitoring: bool, membersCanDeleteScreenshots: bool} $resolved */
        return $resolved;
    }

    /**
     * @return array{screenshotCapture: MonitoringLayer, blurScreenshots: MonitoringLayer, screenshotInterval: MonitoringLayer, idleReminder: MonitoringLayer, usbMonitoring: MonitoringLayer, gitRemoteMonitoring: MonitoringLayer}
     */
    public function sources(?Role $role = null, ?User $user = null): array
    {
        $roleSetting = $role instanceof Role ? $this->overrideForRole($role) : null;
        $userSetting = $user instanceof User ? $this->overrideForUser($user) : null;

        $layerFor = fn(string $column): MonitoringLayer => match (true) {
            !is_null($userSetting?->getAttribute($column)) => MonitoringLayer::Member,
            !is_null($roleSetting?->getAttribute($column)) => MonitoringLayer::Role,
            default                                        => MonitoringLayer::Organization,
        };

        /** @var array{screenshotCapture: MonitoringLayer, blurScreenshots: MonitoringLayer, screenshotInterval: MonitoringLayer, idleReminder: MonitoringLayer, usbMonitoring: MonitoringLayer, gitRemoteMonitoring: MonitoringLayer} */
        return array_map($layerFor, MonitoringSetting::LAYERED_COLUMNS);
    }

    private static function scopeKey(MonitoringScope $scope, mixed $scopeId): string
    {
        return sprintf("%s:%s", $scope->value, $scopeId);
    }
}
