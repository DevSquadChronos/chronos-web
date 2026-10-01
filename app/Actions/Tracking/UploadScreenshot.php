<?php

declare(strict_types = 1);

namespace App\Actions\Tracking;

use App\Actions\Monitoring\ResolveMonitoringSettings;
use App\Enums\IdleReminder;
use App\Enums\ScreenshotInterval;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Screenshot;
use App\Models\TrackingSession;
use App\Models\TrackingSessionPeriod;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UploadScreenshot
{
    public function __construct(private readonly ResolveMonitoringSettings $resolveMonitoringSettings) {}

    /**
     *
     * @return ?array{0: Screenshot, 1: bool, 2: array{screenshotCapture: bool, blurScreenshots: bool, screenshotInterval: ScreenshotInterval, idleReminder: IdleReminder, membersCanDeleteScreenshots: bool}}
     */
    public function handle(
        Organization $organization,
        TrackingSession $trackingSession,
        User $user,
        ?Role $role,
        UploadedFile $file,
        CarbonImmutable $capturedAt,
        int $displayIndex,
        ?int $activityPercent,
        string $clientId,
    ): ?array {
        $period = $trackingSession->periods()
            ->where('started_at', '<=', $capturedAt)
            ->where(fn(Builder $query) => $query->whereNull('ended_at')->orWhere('ended_at', '>=', $capturedAt))
            ->first();

        if (!$period instanceof TrackingSessionPeriod) {
            return null;
        }

        $existing = Screenshot::query()->where('client_id', $clientId)->first();

        $path = $existing instanceof Screenshot ? $existing->path : sprintf(
            '%s/screenshot/%d-%s/%s.%s',
            $organization->slug,
            $user->id,
            Str::slug($user->name),
            Str::uuid()->toString(),
            $file->extension(),
        );

        $disk      = config('filesystems.default');
        $fileBytes = File::get($file->getRealPath());

        Storage::disk($disk)->put($path, $fileBytes);

        $settings        = $this->resolveMonitoringSettings->handle($role, $user);
        $durationSeconds = $settings['screenshotInterval']->value * 60;

        $values = [
            'client_id'                  => $clientId,
            'tracking_session_period_id' => $period->id,
            'captured_at'                => $capturedAt,
            'display_index'              => $displayIndex,
            'time_entry_id'              => $period->time_entry_id,
            'disk'                       => $disk,
            'path'                       => $path,
            'duration_seconds'           => $durationSeconds,
            'content_hash'               => hash('xxh3', $fileBytes),
        ];

        if ($activityPercent !== null) {
            $values['activity_percent'] = $activityPercent;
        }

        $activityAverages = Activity::query()
            ->where('tracking_session_id', $trackingSession->id)
            ->whereBetween('captured_at', [$capturedAt->subSeconds($durationSeconds), $capturedAt])
            ->selectRaw('AVG(mouse_activity_percent) as mouse_avg, AVG(keyboard_activity_percent) as keyboard_avg')
            ->first();

        $mouseAverage = $activityAverages?->getAttribute('mouse_avg');

        if ($mouseAverage !== null) {
            $values['mouse_activity_percent']    = (int) round((float) $mouseAverage);
            $values['keyboard_activity_percent'] = (int) round((float) $activityAverages->getAttribute('keyboard_avg'));
        }

        $screenshot = Screenshot::query()->updateOrCreate(['client_id' => $clientId], $values);

        return [$screenshot, $existing instanceof Screenshot, $settings];
    }
}
