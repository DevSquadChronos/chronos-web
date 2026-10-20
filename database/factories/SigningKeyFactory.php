<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\SigningKey;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<SigningKey> */
class SigningKeyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'key_id'  => Str::lower((string) Str::ulid()),
            'key'     => base64_encode(random_bytes(32)),
        ];
    }

    public function withKey(string $keyId, string $base64Key): static
    {
        return $this->state(['key_id' => $keyId, 'key' => $base64Key]);
    }
}
