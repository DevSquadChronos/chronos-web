<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Enums\TrackingSessionStatus;
use App\Enums\TrackingSubmissionStatus;
use App\Enums\TrackingSubmissionType;
use App\Models\TrackingSubmission;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<TrackingSubmission> */
class TrackingSubmissionFactory extends Factory
{
    use InheritsOrganization;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $startedAt = now()->subMinutes(10);

        return [
            'organization_id'   => $this->currentOrganizationId(),
            'user_id'           => User::factory(),
            'client_session_id' => Str::uuid()->toString(),
            'type'              => TrackingSubmissionType::Session,
            'status'            => TrackingSubmissionStatus::Pending,
            'payload'           => [
                'client_session_id' => Str::uuid()->toString(),
                'task_id'           => 1,
                'started_at'        => $startedAt->toIso8601String(),
                'status'            => TrackingSessionStatus::Running->value,
                'periods'           => [['started_at' => $startedAt->toIso8601String(), 'ended_at' => null]],
            ],
            'received_at' => now(),
        ];
    }

    public function pending(): static
    {
        return $this->state(fn() => ['status' => TrackingSubmissionStatus::Pending, 'processed_at' => null]);
    }

    public function processed(): static
    {
        return $this->state(fn() => ['status' => TrackingSubmissionStatus::Processed, 'processed_at' => now()]);
    }

    public function failed(string $reason = 'failed'): static
    {
        return $this->state(fn() => ['status' => TrackingSubmissionStatus::Failed, 'failure' => $reason]);
    }

    public function forSession(string $clientSessionId): static
    {
        return $this->state(fn() => ['client_session_id' => $clientSessionId]);
    }

    public function session(): static
    {
        return $this->state(fn() => ['type' => TrackingSubmissionType::Session]);
    }

    public function activity(): static
    {
        return $this->state(fn() => [
            'type'    => TrackingSubmissionType::Activity,
            'payload' => [
                'mouse_activity_percent'    => 40,
                'keyboard_activity_percent' => 20,
                'captured_at'               => now()->toIso8601String(),
            ],
        ]);
    }

    public function screenshot(): static
    {
        return $this->state(fn() => [
            'type'    => TrackingSubmissionType::Screenshot,
            'payload' => [
                'client_id'     => Str::uuid()->toString(),
                'captured_at'   => now()->toIso8601String(),
                'display_index' => 0,
                'disk'          => config('filesystems.default'),
                'path'          => 'org/screenshot/' . Str::uuid()->toString() . '.png',
            ],
        ]);
    }

    public function timeReport(): static
    {
        return $this->state(fn() => [
            'type'    => TrackingSubmissionType::TimeReport,
            'payload' => ['elapsed_ms' => 5000, 'captured_at' => now()->toIso8601String()],
        ]);
    }
}
