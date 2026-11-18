<?php

declare(strict_types = 1);

namespace App\Models;

use Database\Factories\ActivityHourFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $organization_id
 * @property int $user_id
 * @property Carbon $slot_start the start of the hour
 * @property int $project_id
 * @property bool $covered
 * @property int $covering_project_id
 * @property bool $in_timer_period
 * @property int $samples
 * @property int $activity_sum
 * @property int $idle_units
 * @property int $zero_samples
 * @property int $meeting_samples
 */
#[Fillable(['user_id', 'slot_start', 'project_id', 'covered', 'covering_project_id', 'in_timer_period', 'samples', 'activity_sum', 'idle_units', 'zero_samples', 'meeting_samples'])]
class ActivityHour extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<ActivityHourFactory> */
    use HasFactory;

    public $timestamps = false;

    public $incrementing = false;

    /** Rows are identified by their composite key and are never fetched one by one. */
    protected $primaryKey = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'slot_start'      => 'datetime',
            'covered'         => 'boolean',
            'in_timer_period' => 'boolean',
        ];
    }
}
