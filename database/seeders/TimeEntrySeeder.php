<?php

declare(strict_types = 1);

namespace Database\Seeders;

use App\Actions\Tracking\DeleteScreenshot;
use App\Enums\TrackingSessionStatus;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Screenshot;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\TrackingSessionPeriod;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class TimeEntrySeeder extends Seeder
{
    private const int DAYS_OF_HISTORY = 30;

    private const int MAX_ENTRIES_PER_DAY = 6;

    private const int SCREENSHOT_INTERVAL_SECONDS = 600;

    public function run(): void
    {
        /** @var Collection<int, Organization> $organizations */
        $organizations = Organization::query()->get();

        foreach ($organizations as $organization) {
            $this->seedOrganization($organization);
        }
    }

    private function seedOrganization(Organization $organization): void
    {
        /** @var Collection<int, int> $memberIds */
        $memberIds = $organization->users()->pluck('users.id');

        if ($memberIds->isEmpty()) {
            return;
        }

        $organization->run(function () use ($memberIds) {
            /** @var Collection<int, Project> $projects */
            $projects = Project::query()->active()->get();

            if ($projects->isEmpty()) {
                return;
            }

            for ($daysAgo = 0; $daysAgo < self::DAYS_OF_HISTORY; $daysAgo++) {
                $this->seedDay(Carbon::today()->subDays($daysAgo), $memberIds, $projects);
            }
        });
    }

    /**
     * @param Collection<int, int>     $memberIds
     * @param Collection<int, Project> $projects
     */
    private function seedDay(Carbon $day, Collection $memberIds, Collection $projects): void
    {
        if ($day->isWeekend()) {
            return;
        }

        $entryCount = random_int(1, self::MAX_ENTRIES_PER_DAY);

        for ($i = 0; $i < $entryCount; $i++) {
            /** @var Project $project */
            $project = $projects->random();

            $entry = TimeEntry::factory()
                ->forProject($project)
                ->forUser($memberIds->random())
                ->lasting(random_int(30, 240) * 60)
                ->onDay($day)
                ->create(['task_id' => $this->taskFor($project)]);

            $this->seedScreenshots($entry, $this->seedTrackingPeriod($entry));
        }
    }

    private function seedTrackingPeriod(TimeEntry $entry): ?TrackingSessionPeriod
    {
        if ($entry->task_id === null) {
            return null;
        }

        $session = TrackingSession::factory()->create([
            'user_id'          => $entry->user_id,
            'task_id'          => $entry->task_id,
            'started_at'       => $entry->started_at,
            'duration_seconds' => $entry->tracked_seconds,
            'status'           => TrackingSessionStatus::Paused,
        ]);

        return TrackingSessionPeriod::factory()->create([
            'tracking_session_id' => $session->id,
            'time_entry_id'       => $entry->id,
            'started_at'          => $entry->started_at,
            'ended_at'            => $entry->ended_at,
        ]);
    }

    private function taskFor(Project $project): ?int
    {
        /** @var ?Task $task */
        $task = Task::query()->forProject($project)->inRandomOrder()->first();

        return $task?->id;
    }

    private function seedScreenshots(TimeEntry $entry, ?TrackingSessionPeriod $period): void
    {
        if (!$period instanceof TrackingSessionPeriod) {
            return;
        }

        $captureCount = intdiv($entry->tracked_seconds, self::SCREENSHOT_INTERVAL_SECONDS);

        for ($capture = 0; $capture < $captureCount; $capture++) {
            $screenshot = Screenshot::factory()->lasting(self::SCREENSHOT_INTERVAL_SECONDS)->create([
                'time_entry_id'              => $entry->id,
                'tracking_session_period_id' => $period->id,
                'captured_at'                => $entry->started_at->copy()->addSeconds($capture * self::SCREENSHOT_INTERVAL_SECONDS),
            ]);

            if (random_int(1, 20) === 1) {
                app(DeleteScreenshot::class)->handle($screenshot);
            }
        }
    }
}
