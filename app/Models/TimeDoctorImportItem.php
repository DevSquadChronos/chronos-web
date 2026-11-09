<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\TimeDoctorImportEntity;
use App\Enums\TimeDoctorImportItemOutcome;
use Database\Factories\TimeDoctorImportItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $time_doctor_import_id
 * @property ?int $time_doctor_import_window_id
 * @property TimeDoctorImportEntity $entity
 * @property TimeDoctorImportItemOutcome $outcome
 * @property ?string $external_id
 * @property string $reason
 * @property ?array<string, mixed> $context
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable([
    'time_doctor_import_id',
    'time_doctor_import_window_id',
    'entity',
    'outcome',
    'external_id',
    'reason',
    'context',
])]
class TimeDoctorImportItem extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<TimeDoctorImportItemFactory> */
    use HasFactory;

    /** @return BelongsTo<TimeDoctorImport, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(TimeDoctorImport::class, 'time_doctor_import_id');
    }

    /** @return BelongsTo<TimeDoctorImportWindow, $this> */
    public function window(): BelongsTo
    {
        return $this->belongsTo(TimeDoctorImportWindow::class, 'time_doctor_import_window_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'entity'  => TimeDoctorImportEntity::class,
            'outcome' => TimeDoctorImportItemOutcome::class,
            'context' => 'array',
        ];
    }
}
