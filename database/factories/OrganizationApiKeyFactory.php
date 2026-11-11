<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\OrganizationApiKey;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<OrganizationApiKey> */
class OrganizationApiKeyFactory extends Factory
{
    use InheritsOrganization;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id'      => fn() => $this->currentOrganizationId(),
            'connected_by_user_id' => User::factory(),
            'key_hash'             => OrganizationApiKey::hashKey(OrganizationApiKey::generateKey()),
        ];
    }

    public function withKey(string $key): static
    {
        return $this->state(fn() => ['key_hash' => OrganizationApiKey::hashKey($key)]);
    }

    public function usedRecently(): static
    {
        return $this->state(fn() => ['last_used_at' => now()]);
    }
}
