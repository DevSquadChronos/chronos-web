<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Enums\SuspiciousActivityPattern;
use App\Models\SuspiciousActivityEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SuspiciousActivityEvent> */
class SuspiciousActivityEventFactory extends Factory
{
    use InheritsOrganization;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $startedAt = CarbonImmutable::instance(fake()->dateTimeBetween('-7 days'));

        return [
            'organization_id'  => fn() => $this->currentOrganizationId(),
            'user_id'          => User::factory(),
            'pattern'          => fake()->randomElement(SuspiciousActivityPattern::cases()),
            'started_at'       => $startedAt,
            'last_occurred_at' => $startedAt,
            'occurrences'      => 1,
        ];
    }

    public function externalDevice(): static
    {
        return $this->state(fn() => ['pattern' => SuspiciousActivityPattern::ExternalDevice]);
    }

    public function suspiciousCommand(): static
    {
        return $this->state(fn() => ['pattern' => SuspiciousActivityPattern::SuspiciousCommand]);
    }

    public function artificialActivity(): static
    {
        return $this->state(fn() => ['pattern' => SuspiciousActivityPattern::ArtificialActivity]);
    }

    public function gitRemoteChanged(): static
    {
        return $this->state(fn() => ['pattern' => SuspiciousActivityPattern::GitRemoteChanged]);
    }

    public function at(CarbonInterface $moment): static
    {
        return $this->state(fn() => [
            'started_at'       => CarbonImmutable::instance($moment),
            'last_occurred_at' => CarbonImmutable::instance($moment),
        ]);
    }

    public function by(User $user): static
    {
        return $this->state(fn() => ['user_id' => $user->id]);
    }
}
