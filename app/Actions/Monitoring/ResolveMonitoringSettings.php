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
            ->when($userIds !== null, fn(Builder $query) => $query->where(
                fn(Builder $query) => $query
                    ->where('scope_type', '!=', MonitoringScope::User)
                    ->orWhere(fn(Builder $query) => $query
                        ->where('scope_type', MonitoringScope::User)
                        ->whereIn('scope_id', $userIds)),
            ))
            ->get()
            ->keyBy(fn(MonitoringSetting $setting): string => $setting->scope_type->value . ':' . $setting->scope_id);

        return $this;
    }

    public function overrideForRole(Role $role): ?MonitoringSetting
    {
        return $this->preloaded instanceof Collection
            ? $this->preloaded->get(MonitoringScope::Role->value . ':' . $role->id)
            : MonitoringSetting::forRole($role);
    }

    public function overrideForUser(User $user): ?MonitoringSetting
    {
        if ($this->preloaded instanceof Collection && ($this->preloadedUserIds === null || in_array($user->id, $this->preloadedUserIds, true))) {
            return $this->preloaded->get(MonitoringScope::User->value . ':' . $user->id);
        }

        return MonitoringSetting::forUser($user);
    }

    private function organizationSetting(): ?MonitoringSetting
    {
        return $this->preloaded instanceof Collection
            ? $this->preloaded->get(MonitoringScope::Organization->value . ':' . tenant()?->getTenantKey())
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

        return [
            'screenshotCapture' => $userSetting->screenshot_capture
                ?? $roleSetting->screenshot_capture
                ?? $organization->screenshot_capture
                ?? $defaults['screenshotCapture'],
            'blurScreenshots' => $userSetting->blur_screenshots
                ?? $roleSetting->blur_screenshots
                ?? $organization->blur_screenshots
                ?? $defaults['blurScreenshots'],
            'screenshotInterval' => $userSetting->screenshot_interval_minutes
                ?? $roleSetting->screenshot_interval_minutes
                ?? $organization->screenshot_interval_minutes
                ?? $defaults['screenshotInterval'],
            'idleReminder' => $userSetting->idle_reminder_minutes
                ?? $roleSetting->idle_reminder_minutes
                ?? $organization->idle_reminder_minutes
                ?? $defaults['idleReminder'],
            'usbMonitoring' => $userSetting->usb_monitoring
                ?? $roleSetting->usb_monitoring
                ?? $organization->usb_monitoring
                ?? $defaults['usbMonitoring'],
            'gitRemoteMonitoring' => $userSetting->git_remote_monitoring
                ?? $roleSetting->git_remote_monitoring
                ?? $organization->git_remote_monitoring
                ?? $defaults['gitRemoteMonitoring'],
            'membersCanDeleteScreenshots' => $organization->members_can_delete_screenshots
                ?? $defaults['membersCanDeleteScreenshots'],
        ];
    }

    /**
     * @return array{screenshotCapture: MonitoringLayer, blurScreenshots: MonitoringLayer, screenshotInterval: MonitoringLayer, idleReminder: MonitoringLayer, usbMonitoring: MonitoringLayer, gitRemoteMonitoring: MonitoringLayer}
     */
    public function sources(?Role $role = null, ?User $user = null): array
    {
        $roleSetting = $role instanceof Role ? $this->overrideForRole($role) : null;
        $userSetting = $user instanceof User ? $this->overrideForUser($user) : null;

        $layerFor = fn(string $column): MonitoringLayer => match (true) {
            $userSetting?->getAttribute($column) !== null => MonitoringLayer::Member,
            $roleSetting?->getAttribute($column) !== null => MonitoringLayer::Role,
            default                                       => MonitoringLayer::Organization,
        };

        return [
            'screenshotCapture'   => $layerFor('screenshot_capture'),
            'blurScreenshots'     => $layerFor('blur_screenshots'),
            'screenshotInterval'  => $layerFor('screenshot_interval_minutes'),
            'idleReminder'        => $layerFor('idle_reminder_minutes'),
            'usbMonitoring'       => $layerFor('usb_monitoring'),
            'gitRemoteMonitoring' => $layerFor('git_remote_monitoring'),
        ];
    }
}
