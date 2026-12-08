<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Enums\UsageKind;
use App\Models\AppUsage;
use App\Models\TrackingSession;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AppUsage> */
class AppUsageFactory extends Factory
{
    use InheritsOrganization;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'organization_id'     => fn(array $attributes) => $this->organizationIdFrom(TrackingSession::class, data_get($attributes, 'tracking_session_id')),
            'tracking_session_id' => fn(array $attributes) => TrackingSession::factory()->state(['organization_id' => $attributes['organization_id']]),
            'kind'                => UsageKind::Application,
            'identifier'          => fake()->lexify('app-????'),
            'seconds'             => fake()->numberBetween(1, 600),
            'captured_at'         => now(),
        ];
    }

    public function application(string $name): static
    {
        return $this->state(fn() => ['kind' => UsageKind::Application, 'identifier' => $name]);
    }

    public function website(string $domain): static
    {
        return $this->state(fn() => ['kind' => UsageKind::Website, 'identifier' => $domain]);
    }

    public function forSession(TrackingSession $session): static
    {
        return $this->state(fn() => ['tracking_session_id' => $session->id]);
    }

    public function at(CarbonInterface $capturedAt): static
    {
        return $this->state(fn() => ['captured_at' => $capturedAt]);
    }
}
