<?php

declare(strict_types = 1);

namespace App\Actions\Sparta;

use App\Models\SpartaConnection;
use App\Models\User;

class RegenerateSpartaKey
{
    /**
     * Replaces the key, so the previous one stops working at once, and returns
     * the new plain key.
     */
    public function handle(SpartaConnection $connection, User $actor): string
    {
        $key = SpartaConnection::generateKey();

        $connection->update([
            'connected_by_user_id' => $actor->id,
            'key_hash'             => SpartaConnection::hashKey($key),
            'last_used_at'         => null,
        ]);

        return $key;
    }
}
