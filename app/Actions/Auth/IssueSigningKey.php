<?php

declare(strict_types = 1);

namespace App\Actions\Auth;

use App\Models\SigningKey;
use App\Models\User;
use Illuminate\Support\Str;

class IssueSigningKey
{
    public function handle(User $user): SigningKey
    {
        $existing = SigningKey::query()->where('user_id', $user->id)->first();

        if ($existing instanceof SigningKey) {
            if ($existing->keyBytes() !== null) {
                return $existing;
            }

            $existing->delete();
        }

        return SigningKey::query()->createOrFirst(
            ['user_id' => $user->id],
            ['key_id' => Str::lower((string) Str::ulid()), 'key' => base64_encode(random_bytes(32))],
        );
    }
}
