<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\TimeDoctorConnectionStatus;
use Database\Factories\TimeDoctorConnectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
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

    /** @return HasMany<TimeDoctorImport, $this> */
    public function imports(): HasMany
    {
        return $this->hasMany(TimeDoctorImport::class);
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
            'email'            => 'encrypted',
            'password'         => 'encrypted',
            'token'            => 'encrypted',
            'token_expires_at' => 'datetime',
            'status'           => TimeDoctorConnectionStatus::class,
        ];
    }
}
