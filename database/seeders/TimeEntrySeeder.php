<?php

declare(strict_types = 1);

namespace Database\Seeders;

use App\Actions\Screencasts\DeleteScreencasts;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Screenshot;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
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

            $this->seedScreenshots($entry);
        }
    }

    private function taskFor(Project $project): ?int
    {
        /** @var ?Task $task */
        $task = Task::query()->forProject($project)->inRandomOrder()->first();

        return $task?->id;
    }

    private function seedScreenshots(TimeEntry $entry): void
    {
        $captureCount = intdiv($entry->tracked_seconds, self::SCREENSHOT_INTERVAL_SECONDS);

        $deletedIds = [];

        for ($capture = 0; $capture < $captureCount; $capture++) {
            $screenshot = Screenshot::factory()->lasting(self::SCREENSHOT_INTERVAL_SECONDS)->create([
                'time_entry_id' => $entry->id,
                'captured_at'   => $entry->started_at->copy()->addSeconds($capture * self::SCREENSHOT_INTERVAL_SECONDS),
            ]);

            if (random_int(1, 20) === 1) {
                $deletedIds[] = $screenshot->id;
            }
        }

        if ($deletedIds !== []) {
            $owner = User::query()->findOrFail($entry->user_id);

            app(DeleteScreencasts::class)->handle($owner, $owner, $deletedIds);
        }
    }
}
