<?php

declare(strict_types = 1);

namespace App\Models;

use App\Builders\ActivitiesBuilder;
use App\Enums\MeetingApp;
use Database\Factories\ActivityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $tracking_session_id
 * @property int $mouse_activity_percent
 * @property int $keyboard_activity_percent
 * @property ?int $keystrokes
 * @property ?int $mouse_movements
 * @property ?MeetingApp $meeting_app
 * @property Carbon $captured_at
 */
#[Fillable(['tracking_session_id', 'mouse_activity_percent', 'keyboard_activity_percent', 'keystrokes', 'mouse_movements', 'meeting_app', 'captured_at'])]
class Activity extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<ActivityFactory> */
    use HasFactory;

    /** @return BelongsTo<TrackingSession, $this> */
    public function trackingSession(): BelongsTo
    {
        return $this->belongsTo(TrackingSession::class);
    }

    /** @param QueryBuilder $query */
    public function newEloquentBuilder($query): ActivitiesBuilder
    {
        return new ActivitiesBuilder($query);
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'captured_at' => 'datetime',
            'meeting_app' => MeetingApp::class,
        ];
    }
}
