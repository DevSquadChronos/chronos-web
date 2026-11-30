<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\TimeDoctorConnectionStatus;
use Database\Factories\TimeDoctorConnectionFactory;
use Illuminate\Bus\Batch;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $connected_by_user_id
 * @property string $company_id
 * @property string $company_name
 * @property ?string $company_timezone
 * @property ?string $email
 * @property ?string $password
 * @property ?string $token
 * @property ?Carbon $token_expires_at
 * @property TimeDoctorConnectionStatus $status
 * @property ?string $import_batch_id
 * @property ?int $import_started_by_user_id
 * @property ?Carbon $import_start_date
 * @property ?array<string, mixed> $import_summary
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable([
    'connected_by_user_id',
    'company_id',
    'company_name',
    'company_timezone',
    'email',
    'password',
    'token',
    'token_expires_at',
    'status',
    'import_batch_id',
    'import_started_by_user_id',
    'import_start_date',
    'import_summary',
])]
#[Hidden(['email', 'password', 'token'])]
class TimeDoctorConnection extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<TimeDoctorConnectionFactory> */
    use HasFactory;

    /** @return BelongsTo<User, $this> */
    public function connectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'connected_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function importStartedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'import_started_by_user_id');
    }

    public function importBatch(): ?Batch
    {
        return $this->import_batch_id === null ? null : Bus::findBatch($this->import_batch_id);
    }

    /** A batch with failed jobs never gets a finish time, so it is over once every job has run or failed. */
    public function importIsRunning(): bool
    {
        $batch = $this->importBatch();

        return $batch instanceof Batch && !$batch->cancelled() && $batch->pendingJobs > $batch->failedJobs;
    }

    /** Stops a running import, so its queued jobs skip themselves instead of failing once the credentials are gone. */
    public function cancelImport(): void
    {
        if ($this->importIsRunning()) {
            $this->importBatch()?->cancel();
        }
    }

    public function credentialsAreStored(): bool
    {
        return $this->email !== null && $this->password !== null;
    }

    public function clearCredentials(): void
    {
        $this->email            = null;
        $this->password         = null;
        $this->token            = null;
        $this->token_expires_at = null;
        $this->status           = TimeDoctorConnectionStatus::CredentialsCleared;
        $this->save();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email'             => 'encrypted',
            'password'          => 'encrypted',
            'token'             => 'encrypted',
            'token_expires_at'  => 'datetime',
            'status'            => TimeDoctorConnectionStatus::class,
            'import_start_date' => 'date',
            'import_summary'    => 'array',
        ];
    }
}
