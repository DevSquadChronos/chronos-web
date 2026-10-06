<?php

declare(strict_types = 1);

namespace App\Models;

use Database\Factories\SigningKeyFactory;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;

/**
 * @property int $id
 * @property int $user_id
 * @property string $key_id
 * @property string $key
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'key_id', 'key'])]
#[Hidden(['key'])]
class SigningKey extends Model
{
    /** @use HasFactory<SigningKeyFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'key' => 'encrypted',
        ];
    }

    public function keyBytes(): ?string
    {
        try {
            $bytes = base64_decode(Crypt::decryptString((string) $this->getRawOriginal('key')), true);
        } catch (DecryptException) {
            return null;
        }

        return $bytes === false || $bytes === '' ? null : $bytes;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
