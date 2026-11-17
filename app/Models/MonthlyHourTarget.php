<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\TargetHourMode;
use Carbon\CarbonImmutable;
use Database\Factories\MonthlyHourTargetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'month'          => 'immutable_date',
            'mode'           => TargetHourMode::class,
            'target_minutes' => 'integer',
        ];
    }
}
