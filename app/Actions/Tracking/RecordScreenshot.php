<?php

declare(strict_types = 1);

namespace App\Actions\Tracking;

use App\Actions\Monitoring\ResolveMonitoringSettings;
use App\Models\Activity;
use App\Models\Role;
use App\Models\Screenshot;
use App\Models\TrackingSession;
use App\Models\TrackingSessionPeriod;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class RecordScreenshot
{
    public function __construct(private readonly ResolveMonitoringSettings $resolveMonitoringSettings) {}

    public function handle(
        TrackingSession $trackingSession,
        User $user,
        ?Role $role,
        string $disk,
        string $path,
        CarbonImmutable $capturedAt,
        int $displayIndex,
        string $clientId,
    ): ?Screenshot {
        $period = $trackingSession->periods()
            ->where('started_at', '<=', $capturedAt)
            ->where(fn(Builder $query) => $query->whereNull('ended_at')->orWhere('ended_at', '>=', $capturedAt))
            ->first();

        if (!$period instanceof TrackingSessionPeriod) {
            return null;
        }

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
        ];

        $activityAverages = Activity::query()
            ->where('tracking_session_id', $trackingSession->id)
            ->whereBetween('captured_at', [$capturedAt->subSeconds($durationSeconds), $capturedAt])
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

        return Screenshot::query()->updateOrCreate(['client_id' => $clientId], $values);
    }
}
