<?php

declare(strict_types = 1);

namespace App\Actions\ExternalApi;

use App\Models\OrganizationApiKey;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

class GenerateApiKey
{
    /**
     * Returns the plain key, which is never stored, or null when the
     * organization is already connected.
     */
    public function handle(User $actor): ?string
    {
        if (OrganizationApiKey::query()->exists()) {
            return null;
        }

        $key = OrganizationApiKey::generateKey();

        try {
            OrganizationApiKey::query()->create([
                'connected_by_user_id' => $actor->id,
                'key_hash'             => OrganizationApiKey::hashKey($key),
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        return $key;
    }
}
