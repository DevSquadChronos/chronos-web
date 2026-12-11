<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Enums\JiraSyncStatus;
use App\Models\JiraConnection;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<JiraConnection> */
class JiraConnectionFactory extends Factory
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
            'site'                 => fake()->unique()->domainWord() . '.atlassian.net',
            'cloud_id'             => fake()->uuid(),
            'access_token'         => 'access-' . fake()->sha256(),
            'refresh_token'        => 'refresh-' . fake()->sha256(),
            'token_expires_at'     => now()->addHour(),
            'sync_status'          => JiraSyncStatus::Idle,
        ];
    }

    public function synced(): static
    {
        return $this->state(fn() => [
            'sync_status'    => JiraSyncStatus::Completed,
            'last_synced_at' => now(),
        ]);
    }

    public function syncing(): static
    {
        return $this->state(fn() => ['sync_status' => JiraSyncStatus::Running]);
    }

    public function failed(string $message): static
    {
        return $this->state(fn() => [
            'sync_status'     => JiraSyncStatus::Failed,
            'last_sync_error' => $message,
        ]);
    }

    public function expiredToken(): static
    {
        return $this->state(fn() => ['token_expires_at' => now()->subMinute()]);
    }
}
