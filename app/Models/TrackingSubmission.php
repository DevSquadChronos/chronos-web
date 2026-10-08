<?php

declare(strict_types = 1);

namespace App\Models;

use App\Builders\TrackingSubmissionsBuilder;
use App\Enums\TrackingSubmissionStatus;
use App\Enums\TrackingSubmissionType;
use Database\Factories\TrackingSubmissionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $user_id
 * @property string $client_session_id
 * @property TrackingSubmissionType $type
 * @property TrackingSubmissionStatus $status
 * @property array<string, mixed> $payload
 * @property ?string $failure
 * @property Carbon $received_at
 * @property ?Carbon $processed_at
 */
#[Fillable(['user_id', 'client_session_id', 'type', 'status', 'payload', 'failure', 'received_at', 'processed_at'])]
class TrackingSubmission extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<TrackingSubmissionFactory> */
    use HasFactory;
    use MassPrunable;

    #[\Override]
    protected $dateFormat = 'Y-m-d H:i:s.v';

    /** @param QueryBuilder $query */
    public function newEloquentBuilder($query): TrackingSubmissionsBuilder
    {
        return new TrackingSubmissionsBuilder($query);
    }

    /** @return TrackingSubmissionsBuilder */
    public function prunable(): Builder
    {
        return static::query()
            ->withoutGlobalScopes()
            ->where(function (Builder $query): void {
                $query
                    ->where(fn(Builder $processed) => $processed
                        ->where('status', TrackingSubmissionStatus::Processed)
                        ->where('processed_at', '<=', now()->subDays(config('tracking.processed_retention_days'))))
                    ->orWhere(fn(Builder $failed) => $failed
                        ->where('status', TrackingSubmissionStatus::Failed)
                        ->where('updated_at', '<=', now()->subDays(config('tracking.failed_retention_days'))));
            });
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'type'         => TrackingSubmissionType::class,
            'status'       => TrackingSubmissionStatus::class,
            'payload'      => 'array',
            'received_at'  => 'datetime',
            'processed_at' => 'datetime',
        ];
    }
}
