<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Enums\SecurityEventSeverity;
use App\Enums\SecurityEventStatus;
use App\Enums\SuspiciousActivityPattern;
use App\Enums\SuspiciousCommandRule;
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
            'severity'         => fn(array $attributes) => $this->severityFor($attributes),
        ];
    }

    public function command(SuspiciousCommandRule $rule): static
    {
        return $this->state(fn() => ['pattern' => SuspiciousActivityPattern::SuspiciousCommand, 'command_rule' => $rule]);
    }

    public function subject(string $subject): static
    {
        return $this->state(fn() => ['subject' => $subject]);
    }

    public function reviewed(User $by): static
    {
        return $this->statusChangedBy(SecurityEventStatus::Reviewed, $by);
    }

    public function dismissed(User $by): static
    {
        return $this->statusChangedBy(SecurityEventStatus::Dismissed, $by);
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

    /** @param array<string, mixed> $attributes */
    private function severityFor(array $attributes): SecurityEventSeverity
    {
        $pattern = $attributes['pattern'];
        $rule    = $attributes['command_rule'] ?? null;

        return ($pattern instanceof SuspiciousActivityPattern ? $pattern : SuspiciousActivityPattern::from($pattern))
            ->severity(is_string($rule) ? SuspiciousCommandRule::tryFrom($rule) : $rule);
    }

    private function statusChangedBy(SecurityEventStatus $status, User $by): static
    {
        return $this->state(fn() => [
            'status'            => $status,
            'status_changed_by' => $by->id,
            'status_changed_at' => now(),
        ]);
    }
}
