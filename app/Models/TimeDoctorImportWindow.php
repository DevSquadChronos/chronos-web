<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\TimeDoctorImportWindowStatus;
use Database\Factories\TimeDoctorImportWindowFactory;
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
 * @property int $time_doctor_import_id
 * @property string $time_doctor_user_id
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property TimeDoctorImportWindowStatus $status
 * @property int $attempts
 * @property ?string $last_error
 * @property int $created
 * @property int $updated
 * @property int $skipped
 * @property int $failed
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable([
    'time_doctor_import_id',
    'time_doctor_user_id',
    'starts_on',
    'ends_on',
    'status',
    'attempts',
    'last_error',
    'created',
    'updated',
    'skipped',
    'failed',
])]
class TimeDoctorImportWindow extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<TimeDoctorImportWindowFactory> */
    use HasFactory;

    /** @return BelongsTo<TimeDoctorImport, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(TimeDoctorImport::class, 'time_doctor_import_id');
    }

    /** @return HasMany<TimeDoctorImportItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(TimeDoctorImportItem::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on'   => 'date',
            'status'    => TimeDoctorImportWindowStatus::class,
            'attempts'  => 'integer',
            'created'   => 'integer',
            'updated'   => 'integer',
            'skipped'   => 'integer',
            'failed'    => 'integer',
        ];
    }
}
