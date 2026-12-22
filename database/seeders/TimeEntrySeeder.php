<?php

declare(strict_types = 1);

namespace Database\Seeders;

use App\Enums\TrackingSessionStatus;
use App\Models\GitRemoteEvent;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Screenshot;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\TrackingSessionPeriod;
use App\Models\UsbDeviceEvent;
use App\Models\UsbVolumeFile;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TimeEntrySeeder extends Seeder
{
    private const int DAYS_OF_HISTORY = 14;

    private const int MAX_ENTRIES_PER_DAY = 3;

    private const int SCREENSHOT_INTERVAL_SECONDS = 1800;

    private const int USB_SESSIONS_PER_MEMBER = 3;

    private const int USB_SNAPSHOT_FILES = 10;

    private const int DEVICE_EVENT_MEMBERS = 5;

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

        $organization->run(fn() => DB::transaction(function () use ($memberIds): void {
            /** @var Collection<int, Project> $projects */
            $projects = Project::query()->active()->get();

            if ($projects->isEmpty()) {
                return;
            }

            for ($daysAgo = 0; $daysAgo < self::DAYS_OF_HISTORY; $daysAgo++) {
                $this->seedDay(Carbon::today()->subDays($daysAgo), $memberIds, $projects);
            }

            $deviceMemberIds = $memberIds->take(self::DEVICE_EVENT_MEMBERS);

            $deviceMemberIds->each(fn(int $memberId) => $this->seedUsbDevices($memberId));
            $deviceMemberIds->each(fn(int $memberId) => $this->seedGitRemotes($memberId));
        }));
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

    /**
     * Seeds a few USB storage connect/remove pairs, the first of them with a small file snapshot.
     */
    private function seedUsbDevices(int $memberId): void
    {
        for ($pair = 0; $pair < self::USB_SESSIONS_PER_MEMBER; $pair++) {
            $connectedAt = Carbon::today()->subDays(fake()->numberBetween(0, self::DAYS_OF_HISTORY - 1))->setTime(fake()->numberBetween(9, 17), fake()->numberBetween(0, 59));
            $fileCount   = $pair === 0 ? self::USB_SNAPSHOT_FILES : 0;

            $connected = UsbDeviceEvent::factory()
                ->withFileSnapshot($fileCount)
                ->create(['user_id' => $memberId, 'occurred_at' => $connectedAt]);

            UsbVolumeFile::factory()->count($fileCount)->for($connected, 'usbDeviceEvent')->create();

            UsbDeviceEvent::factory()->removed()->create([
                'user_id'           => $memberId,
                'device_identifier' => $connected->device_identifier,
                'volume_name'       => $connected->volume_name,
                'volume_uuid'       => $connected->volume_uuid,
                'vendor'            => $connected->vendor,
                'model'             => $connected->model,
                'vendor_id'         => $connected->vendor_id,
                'product_id'        => $connected->product_id,
                'capacity_bytes'    => $connected->capacity_bytes,
                'filesystem'        => $connected->filesystem,
                'occurred_at'       => $connectedAt->copy()->addMinutes(fake()->numberBetween(5, 120)),
            ]);
        }
    }

    /**
     * Seeds the life of one repository's remotes: origin added, then pointed elsewhere,
     * an upstream added over SSH, and the upstream removed again.
     */
    private function seedGitRemotes(int $memberId): void
    {
        $repositoryPath = '/Users/' . fake()->userName() . '/Projects/' . fake()->slug(2);
        $addedAt        = Carbon::today()->subDays(fake()->numberBetween(3, self::DAYS_OF_HISTORY - 1))->setTime(fake()->numberBetween(9, 17), fake()->numberBetween(0, 59));

        $origin   = GitRemoteEvent::factory()->create(['user_id' => $memberId, 'repository_path' => $repositoryPath, 'occurred_at' => $addedAt]);
        $upstream = GitRemoteEvent::factory()->ssh()->create(['user_id' => $memberId, 'repository_path' => $repositoryPath, 'remote_name' => 'upstream', 'occurred_at' => $addedAt->copy()->addDay()]);

        GitRemoteEvent::factory()->changed()->create(['user_id' => $memberId, 'repository_path' => $repositoryPath, 'previous_url' => $origin->url, 'occurred_at' => $addedAt->copy()->addDays(2)]);
        GitRemoteEvent::factory()->removed()->create(['user_id' => $memberId, 'repository_path' => $repositoryPath, 'remote_name' => 'upstream', 'url' => $upstream->url, 'occurred_at' => $addedAt->copy()->addDays(3)]);
    }

    private function seedTrackingPeriod(TimeEntry $entry): ?TrackingSessionPeriod
    {
        if (is_null($entry->task_id)) {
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
            Screenshot::factory()->lasting(self::SCREENSHOT_INTERVAL_SECONDS)->create([
                'time_entry_id'              => $entry->id,
                'tracking_session_period_id' => $period->id,
                'captured_at'                => $entry->started_at->copy()->addSeconds($capture * self::SCREENSHOT_INTERVAL_SECONDS),
            ]);
        }
    }
}
