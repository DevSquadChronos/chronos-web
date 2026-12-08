<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\SuspiciousActivityEvent;
use App\Models\SuspiciousActivityOccurrence;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<SuspiciousActivityOccurrence> */
class SuspiciousActivityOccurrenceFactory extends Factory
{
    use InheritsOrganization;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'organization_id'              => fn(array $attributes) => $this->organizationIdFrom(SuspiciousActivityEvent::class, $attributes['suspicious_activity_event_id'] ?? null),
            'suspicious_activity_event_id' => SuspiciousActivityEvent::factory(),
            'user_id'                      => fn(array $attributes) => $this->event($attributes)->user_id,
            'pattern'                      => fn(array $attributes) => $this->event($attributes)->pattern,
            'client_event_id'              => fake()->uuid(),
            'computer_name'                => Str::upper(fake()->lexify('????')) . '-MBP-' . fake()->numerify('##'),
            'occurred_at'                  => fn(array $attributes) => $this->event($attributes)->started_at,
            'details'                      => null,
        ];
    }

    /** @param array<string, mixed> $attributes */
    private function event(array $attributes): SuspiciousActivityEvent
    {
        $event = $attributes['suspicious_activity_event_id'];

        if ($event instanceof SuspiciousActivityEvent) {
            return $event;
        }

        return SuspiciousActivityEvent::query()->withoutGlobalScopes()->whereKey($event)->firstOrFail();
    }
}
