<?php

declare(strict_types = 1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\ActivitySlotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $organization_id
 * @property int $user_id
 * @property Carbon $slot_start
 * @property int $project_id 0 when the sample's session has no task
 * @property bool $covered inside any time entry, running ones included
 * @property int $covering_project_id project of the latest-started covering entry; 0 when not covered or the entry has no project
 * @property bool $in_timer_period inside one of the sample's own session timer periods
 * @property int $samples
 * @property int $activity_sum sum of the higher of mouse and keyboard activity
 * @property int $idle_units sum of 100 minus that activity outside meetings; idle seconds are idle_units * 60 / 100
 * @property int $zero_samples samples outside meetings with neither mouse nor keyboard activity
 * @property int $meeting_samples samples captured during a meeting
 */
#[Fillable(['user_id', 'slot_start', 'project_id', 'covered', 'covering_project_id', 'in_timer_period', 'samples', 'activity_sum', 'idle_units', 'zero_samples', 'meeting_samples'])]
class ActivitySlot extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<ActivitySlotFactory> */
    use HasFactory;

    public const int SLOT_SECONDS = 300;

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = null;

    /**
     * @param literal-string $column
     * @param ?array<int, int> $projectIds
     * @return array{literal-string, list<int>}
     */
    public static function inProjects(string $column, ?array $projectIds): array
    {
        if ($projectIds === null) {
            return ['1 = 1', []];
        }

        if ($projectIds === []) {
            return ['1 = 0', []];
        }

        return ["{$column} IN (" . str_repeat('?, ', count($projectIds) - 1) . '?)', array_values(array_map(intval(...), $projectIds))];
    }

    /**
     * @param ?array<int, int> $projectIds
     * @return array{literal-string, list<int>}
     */
    public static function coveredBy(?array $projectIds): array
    {
        [$condition, $bindings] = self::inProjects('covering_project_id', $projectIds);

        return ["covered = 1 AND {$condition}", $bindings];
    }

    public static function slotStart(CarbonInterface $instant): CarbonImmutable
    {
        $utc = CarbonImmutable::instance($instant)->utc();

        return $utc->setTime($utc->hour, $utc->minute - $utc->minute % 5);
    }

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
