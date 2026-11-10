<?php

declare(strict_types = 1);

namespace App\Actions\ExternalApi;

use App\Models\OrganizationApiKey;
use App\Models\User;

class RegenerateApiKey
{
    /**
     * Replaces the key, so the previous one stops working at once, and returns
     * the new plain key.
     */
    public function handle(OrganizationApiKey $connection, User $actor): string
    {
        $key = OrganizationApiKey::generateKey();

        $connection->update([
            'connected_by_user_id' => $actor->id,
            'key_hash'             => OrganizationApiKey::hashKey($key),
            'last_used_at'         => null,
        ]);

        return $key;
    }
}
