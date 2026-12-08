<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\TargetHourMode;
use App\Support\TargetHours\WorkdaysInMonth;
use Carbon\CarbonImmutable;
use Database\Factories\MonthlyHourTargetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $user_id
 * @property CarbonImmutable $month
 * @property TargetHourMode $mode
 * @property int $target_minutes
 * @property ?string $note
 */
#[Fillable(['month', 'mode', 'target_minutes', 'note'])]
class MonthlyHourTarget extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<MonthlyHourTargetFactory> */
    use HasFactory;
    use SoftDeletes;

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'month'          => 'immutable_date',
            'mode'           => TargetHourMode::class,
            'target_minutes' => 'integer',
        ];
    }

    /**
     * How many days the target is spread over: the month's workdays for a month total, one for a per-workday target.
     */
    public function workdayDivisor(): int
    {
        return $this->mode === TargetHourMode::MonthTotal
            ? WorkdaysInMonth::count($this->month)
            : 1;
    }

    public function dailyGoalSeconds(): float
    {
        return $this->target_minutes * CarbonImmutable::SECONDS_PER_MINUTE / $this->workdayDivisor();
    }

    /**
     * The user's target for the month starting on $monthStart (a Y-m-d date, the first of the month).
     *
     * @param Builder<MonthlyHourTarget> $query
     */
    #[Scope]
    protected function forUserMonth(Builder $query, User $user, string $monthStart): void
    {
        $query
            ->where('user_id', $user->id)
            ->whereDate('month', $monthStart);
    }
}
