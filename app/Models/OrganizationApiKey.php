<?php

declare(strict_types = 1);

namespace App\Models;

use Database\Factories\OrganizationApiKeyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $connected_by_user_id
 * @property string $key_hash
 * @property ?Carbon $last_used_at
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable([
    'connected_by_user_id',
    'key_hash',
    'last_used_at',
])]
#[Hidden(['key_hash'])]
class OrganizationApiKey extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<OrganizationApiKeyFactory> */
    use HasFactory;

    public const string KEY_PREFIX = 'chr_';

    public static function generateKey(): string
    {
        return self::KEY_PREFIX . Str::random(48);
    }

    public static function hashKey(string $key): string
    {
        return hash('sha256', $key);
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<User, $this> */
    public function connectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'connected_by_user_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
        ];
    }
}
