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
 * @property int $project_id
 * @property bool $covered
 * @property string $covering_projects
 * @property bool $in_timer_period
 * @property int $samples
 * @property int $activity_sum
 * @property int $idle_units
 * @property int $zero_samples
 * @property int $meeting_samples
 */
#[Fillable(['user_id', 'slot_start', 'project_id', 'covered', 'covering_projects', 'in_timer_period', 'samples', 'activity_sum', 'idle_units', 'zero_samples', 'meeting_samples'])]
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
     * Samples inside an entry on any of the projects; `covering_projects` lists every covering entry's project as `,3,7,`.
     *
     * @param ?array<int, int> $projectIds
     * @return array{literal-string, list<string>}
     */
    public static function coveredBy(?array $projectIds): array
    {
        if ($projectIds === null) {
            return ['covered = 1', []];
        }

        if ($projectIds === []) {
            return ['1 = 0', []];
        }

        return ['covered = 1 AND covering_projects REGEXP ?', [',(' . implode('|', array_map(intval(...), $projectIds)) . '),']];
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
