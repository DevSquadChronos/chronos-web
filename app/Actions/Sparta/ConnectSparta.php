<?php

declare(strict_types = 1);

namespace App\Actions\Sparta;

use App\Models\SpartaConnection;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

class ConnectSparta
{
    /**
     * Returns the plain key, which is never stored, or null when the
     * organization is already connected.
     */
    public function handle(User $actor): ?string
    {
        if (SpartaConnection::query()->exists()) {
            return null;
        }

        $key = SpartaConnection::generateKey();

        try {
            SpartaConnection::query()->create([
                'connected_by_user_id' => $actor->id,
                'key_hash'             => SpartaConnection::hashKey($key),
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        return $key;
    }
}
