<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Enums\TimeEntrySource;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/** @extends Factory<TimeEntry> */
class TimeEntryFactory extends Factory
{
    use InheritsOrganization;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $seconds = fake()->numberBetween(15 * 60, 4 * 3600);

        return [
            'organization_id'  => fn(array $attributes) => $this->organizationIdFrom(Project::class, $attributes['project_id'] ?? null),
            'project_id'       => fn(array $attributes) => Project::factory()->state(['organization_id' => $attributes['organization_id']]),
            'task_id'          => null,
            'user_id'          => fake()->numberBetween(1, 100),
            'captured_seconds' => $seconds,
            'tracked_seconds'  => $seconds,
            ...$this->withinDay(Carbon::today()->subDays(fake()->numberBetween(0, 6)), $seconds),
        ];
    }

    public function onDay(CarbonInterface $day): static
    {
        return $this->state(function (array $attributes) use ($day) {
            /** @var int $seconds */
            $seconds = $attributes['captured_seconds'];

            return $this->withinDay(Carbon::parse($day), $seconds);
        });
    }

    public function forUser(int $userId): static
    {
        return $this->state(fn() => ['user_id' => $userId]);
    }

    public function forProject(Project $project): static
    {
        return $this->state(fn() => ['project_id' => $project->id]);
    }

    public function forTask(Task $task): static
    {
        return $this->state(fn() => [
            'project_id' => $task->project_id,
            'task_id'    => $task->id,
        ]);
    }

    public function lasting(int $seconds): static
    {
        return $this->state(fn(array $attributes) => [
            'captured_seconds' => $seconds,
            'tracked_seconds'  => $seconds,
            ...$this->withinDay(Carbon::parse($attributes['started_at']), $seconds),
        ]);
    }

    public function manuallyAdjusted(): static
    {
        return $this->state(fn() => ['manually_adjusted_at' => Carbon::now()]);
    }

    public function manual(): static
    {
        return $this->state(fn() => [
            'source'               => TimeEntrySource::Manual,
            'manually_adjusted_at' => Carbon::now(),
        ]);
    }

    public function pto(): static
    {
        return $this->state(fn(array $attributes) => [
            'project_id'           => null,
            'task_id'              => null,
            'source'               => TimeEntrySource::Pto,
            'captured_seconds'     => 8 * 3600,
            'tracked_seconds'      => 8 * 3600,
            'manually_adjusted_at' => Carbon::now(),
            ...$this->withinDay(Carbon::parse($attributes['started_at']), 8 * 3600),
        ]);
    }

    public function open(): static
    {
        return $this->state(fn() => [
            'ended_at'         => null,
            'captured_seconds' => 0,
            'tracked_seconds'  => 0,
        ]);
    }

    public function withDiscardedIdle(int $seconds): static
    {
        return $this->state(fn(array $attributes) => [
            'tracked_seconds' => max(0, $attributes['captured_seconds'] - $seconds),
        ]);
    }

    /** @return array{started_at: Carbon, ended_at: Carbon} */
    private function withinDay(Carbon $day, int $seconds): array
    {
        $latestStart = max(0, 86399 - $seconds);
        $startedAt   = $day->copy()->startOfDay()->addSeconds(fake()->numberBetween(0, $latestStart));

        return [
            'started_at' => $startedAt,
            'ended_at'   => $startedAt->copy()->addSeconds($seconds),
        ];
    }
}
