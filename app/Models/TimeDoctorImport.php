<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\TimeDoctorImportPhase;
use App\Enums\TimeDoctorImportStatus;
use Database\Factories\TimeDoctorImportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property ?int $time_doctor_connection_id
 * @property int $started_by_user_id
 * @property ?Carbon $start_date
 * @property TimeDoctorImportStatus $status
 * @property ?TimeDoctorImportPhase $current_phase
 * @property int $total_steps
 * @property int $completed_steps
 * @property ?Carbon $started_at
 * @property ?Carbon $finished_at
 * @property ?string $last_error
 * @property ?array{users?: array{created: int, updated: int, skipped: int, failed: int}, projects?: array{created: int, updated: int, skipped: int, failed: int}, tasks?: array{created: int, updated: int, skipped: int, failed: int}, worklogs?: array{created: int, updated: int, skipped: int, failed: int}, memberships?: array{created: int, updated: int, skipped: int, failed: int}, notes?: list<string>} $summary
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable([
    'time_doctor_connection_id',
    'started_by_user_id',
    'start_date',
    'status',
    'current_phase',
    'total_steps',
    'completed_steps',
    'started_at',
    'finished_at',
    'last_error',
    'summary',
])]
class TimeDoctorImport extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<TimeDoctorImportFactory> */
    use HasFactory;

    /** @return BelongsTo<TimeDoctorConnection, $this> */
    public function connection(): BelongsTo
    {
        return $this->belongsTo(TimeDoctorConnection::class, 'time_doctor_connection_id');
    }

    /** @return BelongsTo<User, $this> */
    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by_user_id');
    }

    /** @return HasMany<TimeDoctorImportItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(TimeDoctorImportItem::class);
    }

    /** @return HasMany<TimeDoctorImportWindow, $this> */
    public function windows(): HasMany
    {
        return $this->hasMany(TimeDoctorImportWindow::class);
    }

    public function isFinished(): bool
    {
        return $this->status->isFinished();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'start_date'      => 'date',
            'status'          => TimeDoctorImportStatus::class,
            'current_phase'   => TimeDoctorImportPhase::class,
            'total_steps'     => 'integer',
            'completed_steps' => 'integer',
            'started_at'      => 'datetime',
            'finished_at'     => 'datetime',
            'summary'         => 'array',
        ];
    }
}
