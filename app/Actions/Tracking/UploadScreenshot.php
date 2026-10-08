<?php

declare(strict_types = 1);

namespace App\Actions\Tracking;

use App\Actions\Monitoring\ResolveMonitoringSettings;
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
     * Writes the uploaded image to the default disk and returns where it went.
     * The request does this part because an uploaded file cannot be queued.
     *
     * @return array{disk: string, path: string}
     */
    public function store(
        Organization $organization,
        User $user,
        UploadedFile $file,
        string $clientId,
    ): array {
        $existing = Screenshot::query()->where('client_id', $clientId)->first();

        $path = $existing instanceof Screenshot ? $existing->path : sprintf(
            '%s/screenshot/%d-%s/%s.%s',
            $organization->slug,
            $user->id,
            Str::slug($user->name),
            $clientId,
            $file->extension(),
        );

        $disk = config('filesystems.default');

        Storage::disk($disk)->put($path, File::get($file->getRealPath()));

        return ['disk' => $disk, 'path' => $path];
    }

    /**
     * Records an already stored screenshot against the period it was captured in.
     * Returns null when no period of the session covers the capture instant.
     */
    public function record(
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
            ->selectRaw('AVG(mouse_activity_percent) as mouse_avg, AVG(keyboard_activity_percent) as keyboard_avg')
            ->first();

        $mouseAverage = $activityAverages?->getAttribute('mouse_avg');

        if ($mouseAverage !== null) {
            $values['mouse_activity_percent']    = (int) round((float) $mouseAverage);
            $values['keyboard_activity_percent'] = (int) round((float) $activityAverages->getAttribute('keyboard_avg'));
        }

        return Screenshot::query()->updateOrCreate(['client_id' => $clientId], $values);
    }
}
