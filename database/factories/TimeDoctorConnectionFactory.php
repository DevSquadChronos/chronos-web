<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Enums\TimeDoctorConnectionStatus;
use App\Models\TimeDoctorConnection;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TimeDoctorConnection> */
class TimeDoctorConnectionFactory extends Factory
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
            'company_id'           => fake()->bothify('??##??##'),
            'company_name'         => fake()->company(),
            'company_timezone'     => fake()->timezone(),
            'email'                => fake()->safeEmail(),
            'password'             => 'password-' . fake()->sha256(),
            'token'                => 'token-' . fake()->sha256(),
            'token_expires_at'     => now()->addDay(),
            'status'               => TimeDoctorConnectionStatus::Connected,
        ];
    }

    public function withoutCredentials(): static
    {
        return $this->state(fn() => [
            'email'            => null,
            'password'         => null,
            'token'            => null,
            'token_expires_at' => null,
            'status'           => TimeDoctorConnectionStatus::CredentialsCleared,
        ]);
    }

    public function expiredToken(): static
    {
        return $this->state(fn() => ['token_expires_at' => now()->subMinute()]);
    }
}
