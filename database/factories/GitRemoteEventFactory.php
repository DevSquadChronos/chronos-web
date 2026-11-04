<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Enums\GitRemoteAction;
use App\Models\GitRemoteEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<GitRemoteEvent> */
class GitRemoteEventFactory extends Factory
{
    use InheritsOrganization;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'organization_id' => fn() => $this->currentOrganizationId(),
            'user_id'         => User::factory(),
            'client_event_id' => fake()->uuid(),
            'action'          => GitRemoteAction::Added,
            'repository_path' => '/Users/' . fake()->userName() . '/Projects/' . fake()->slug(2),
            'remote_name'     => 'origin',
            'url'             => 'https://github.com/' . fake()->userName() . '/' . fake()->slug(2) . '.git',
            'previous_url'    => null,
            'occurred_at'     => now(),
        ];
    }

    public function changed(): static
    {
        return $this->state(fn() => [
            'action'       => GitRemoteAction::Changed,
            'previous_url' => 'https://github.com/' . fake()->userName() . '/' . fake()->slug(2) . '.git',
        ]);
    }

    public function removed(): static
    {
        return $this->state(fn() => ['action' => GitRemoteAction::Removed]);
    }

    public function ssh(): static
    {
        return $this->state(fn() => ['url' => 'git@github.com:' . fake()->userName() . '/' . fake()->slug(2) . '.git']);
    }

    public function by(User $user): static
    {
        return $this->state(fn() => ['user_id' => $user->id]);
    }
}
