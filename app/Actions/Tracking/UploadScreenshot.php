<?php

declare(strict_types = 1);

namespace App\Actions\Tracking;

use App\Actions\Monitoring\ResolveMonitoringSettings;
use App\Enums\IdleReminder;
use App\Enums\ScreenshotInterval;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Screenshot;
use App\Models\TrackingSessionPeriod;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UploadScreenshot
{
    public function __construct(private readonly ResolveMonitoringSettings $resolveMonitoringSettings) {}

    /**
     * @return array{0: Screenshot, 1: bool, 2: array{screenshotCapture: bool, blurScreenshots: bool, screenshotInterval: ScreenshotInterval, idleReminder: IdleReminder, membersCanDeleteScreenshots: bool}}
     *         screenshot, whether it already existed, and the effective monitoring settings used
     */
    public function handle(
        Organization $organization,
        TrackingSessionPeriod $period,
        User $user,
        ?Role $role,
        UploadedFile $file,
        CarbonImmutable $capturedAt,
        int $displayIndex,
    ): array {
        $existing = Screenshot::query()
            ->where('tracking_session_period_id', $period->id)
            ->where('captured_at', $capturedAt)
            ->where('display_index', $displayIndex)
            ->first();

        $path = $existing instanceof Screenshot ? $existing->path : sprintf(
            '%s/screenshot/%d-%s/%s.%s',
            $organization->slug,
            $user->id,
            Str::slug($user->name),
            Str::uuid()->toString(),
            $file->extension(),
        );

        $disk = config('filesystems.default');

        Storage::disk($disk)->put($path, File::get($file->getRealPath()));

        $settings = $this->resolveMonitoringSettings->handle($role, $user);

        $screenshot = Screenshot::query()->updateOrCreate(
            [
                'tracking_session_period_id' => $period->id,
                'captured_at'                => $capturedAt,
                'display_index'              => $displayIndex,
            ],
            [
                'disk'             => $disk,
                'path'             => $path,
                'duration_seconds' => $settings['screenshotInterval']->value * 60,
            ]
        );

        return [$screenshot, $existing instanceof Screenshot, $settings];
    }
}
