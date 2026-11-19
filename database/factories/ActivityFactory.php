<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Enums\MeetingApp;
use App\Models\Activity;
use App\Models\TrackingSession;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Activity> */
class ActivityFactory extends Factory
{
    use InheritsOrganization;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'organization_id'           => fn(array $attributes) => $this->organizationIdFrom(TrackingSession::class, $attributes['tracking_session_id'] ?? null),
            'tracking_session_id'       => fn(array $attributes) => TrackingSession::factory()->state(['organization_id' => $attributes['organization_id']]),
            'mouse_activity_percent'    => fake()->numberBetween(0, 100),
            'keyboard_activity_percent' => fake()->numberBetween(0, 100),
            'keystrokes'                => fake()->numberBetween(0, 400),
            'mouse_movements'           => fake()->numberBetween(0, 800),
            'captured_at'               => now(),
        ];
    }

    public function idle(): static
    {
        return $this->state(fn() => [
            'mouse_activity_percent'    => 0,
            'keyboard_activity_percent' => 0,
        ]);
    }

    public function active(): static
    {
        return $this->state(fn() => [
            'mouse_activity_percent'    => 60,
            'keyboard_activity_percent' => 40,
        ]);
    }

    public function inMeeting(MeetingApp $meetingApp = MeetingApp::Zoom): static
    {
        return $this->state(fn() => ['meeting_app' => $meetingApp]);
    }

    public function withoutCounts(): static
    {
        return $this->state(fn() => [
            'keystrokes'      => null,
            'mouse_movements' => null,
        ]);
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
