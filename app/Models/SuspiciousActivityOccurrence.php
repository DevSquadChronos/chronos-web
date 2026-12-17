<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\SuspiciousActivityPattern;
use Carbon\CarbonImmutable;
use Database\Factories\SuspiciousActivityOccurrenceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * One trigger as the desktop app reported it. The client event id makes a retried report a no-op, and the details
 * (such as the command text) are encrypted at rest and never serialized.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $user_id
 * @property int $suspicious_activity_event_id
 * @property SuspiciousActivityPattern $pattern
 * @property string $client_event_id
 * @property string|null $computer_name
 * @property CarbonImmutable $occurred_at
 * @property array<string, string|null>|null $details
 * @property int|null $window_seconds Seconds of input an artificial-activity trigger covers, kept out of the encrypted details so it can be summed in SQL.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'suspicious_activity_event_id', 'pattern', 'client_event_id', 'computer_name', 'occurred_at', 'details', 'window_seconds'])]
#[Hidden(['details'])]
class SuspiciousActivityOccurrence extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<SuspiciousActivityOccurrenceFactory> */
    use HasFactory;

    /** @return BelongsTo<SuspiciousActivityEvent, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(SuspiciousActivityEvent::class, 'suspicious_activity_event_id');
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'pattern'        => SuspiciousActivityPattern::class,
            'occurred_at'    => 'immutable_datetime',
            'details'        => 'encrypted:array',
            'window_seconds' => 'integer',
        ];
    }
}
