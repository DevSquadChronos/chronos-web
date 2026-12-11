<?php

declare(strict_types = 1);

namespace App\Actions\Tracking;

use App\Actions\Monitoring\ResolveMonitoringSettings;
use App\DTO\Tracking\ScreenshotCaptureDTO;
use App\Jobs\GenerateScreenshotThumbnailJob;
use App\Models\Activity;
use App\Models\Role;
use App\Models\Screenshot;
use App\Models\TrackingSession;
use App\Models\TrackingSessionPeriod;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class RecordScreenshot
{
    public function __construct(private readonly ResolveMonitoringSettings $resolveMonitoringSettings) {}

    public function handle(
        TrackingSession $trackingSession,
        User $user,
        ?Role $role,
        ScreenshotCaptureDTO $capture,
    ): ?Screenshot {
        $period = $trackingSession->periods()
            ->where('started_at', '<=', $capture->capturedAt)
            ->where(fn(Builder $query) => $query->whereNull('ended_at')->orWhere('ended_at', '>=', $capture->capturedAt))
            ->first();

        if (!$period instanceof TrackingSessionPeriod) {
            return null;
        }

        $settings        = $this->resolveMonitoringSettings->handle($role, $user);
        $durationSeconds = $settings['screenshotInterval']->value * 60;

        $values = [
            'user_id'                    => $user->id,
            'client_id'                  => $capture->clientId,
            'tracking_session_period_id' => $period->id,
            'captured_at'                => $capture->capturedAt,
            'display_index'              => $capture->displayIndex,
            'time_entry_id'              => $period->time_entry_id,
            'disk'                       => $capture->disk,
            'path'                       => $capture->path,
            'duration_seconds'           => $durationSeconds,
        ];

        $activityAverages = Activity::query()
            ->where('tracking_session_id', $trackingSession->id)
            ->whereBetween('captured_at', [$capture->capturedAt->subSeconds($durationSeconds), $capture->capturedAt])
            ->selectRaw('AVG(mouse_activity_percent) as mouse_avg, AVG(keyboard_activity_percent) as keyboard_avg, SUM(keystrokes) as keystrokes_sum, SUM(mouse_movements) as mouse_movements_sum')
            ->first();

        $mouseAverage = $activityAverages?->getAttribute('mouse_avg');

        if ($mouseAverage !== null) {
            $values['mouse_activity_percent']    = (int) round((float) $mouseAverage);
            $values['keyboard_activity_percent'] = (int) round((float) $activityAverages->getAttribute('keyboard_avg'));
        }

        $keystrokesSum     = $activityAverages?->getAttribute('keystrokes_sum');
        $mouseMovementsSum = $activityAverages?->getAttribute('mouse_movements_sum');

        $values['keystrokes']      = $keystrokesSum === null ? null : (int) $keystrokesSum;
        $values['mouse_movements'] = $mouseMovementsSum === null ? null : (int) $mouseMovementsSum;

        $screenshot = Screenshot::query()->updateOrCreate(['client_id' => $capture->clientId, 'user_id' => $user->id], $values);

        if (is_null($screenshot->thumbnail_path)) {
            GenerateScreenshotThumbnailJob::dispatch($screenshot)->afterCommit();
        }

        return $screenshot;
    }
}
