<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\AlertNotificationKind;
use Database\Factories\AlertNotificationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $alert_id
 * @property int $user_id
 * @property ?int $task_id
 * @property AlertNotificationKind $kind
 * @property string $crossing_key
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable([
    'alert_id',
    'user_id',
    'task_id',
    'kind',
    'crossing_key',
])]
class AlertNotification extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<AlertNotificationFactory> */
    use HasFactory;

    /** @return BelongsTo<Alert, $this> */
    public function alert(): BelongsTo
    {
        return $this->belongsTo(Alert::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => AlertNotificationKind::class,
        ];
    }
}
