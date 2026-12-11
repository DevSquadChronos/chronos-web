<?php

declare(strict_types = 1);

namespace Database\Seeders;

use App\Enums\TrackingSessionStatus;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Screenshot;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use App\Models\TrackingSession;
use App\Models\TrackingSessionPeriod;
use App\Models\User;
use Carbon\CarbonImmutable;
use GdImage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class UserDashboardSeeder extends Seeder
{
    private const string EMAIL = 'dev@devsquad.com';

    private const int DAYS_OF_HISTORY = 30;

    private const int MAX_PROJECTS = 6;

    private const array PROJECT_WEIGHTS = [40, 24, 16, 10, 6, 4];

    private const int SCREENSHOT_INTERVAL_SECONDS = 600;

    private const int ACTIVITY_SAMPLE_SECONDS = 60;

    private const int IDLE_SAMPLE_PERCENT = 12;

    private const int SKIPPED_BLOCK_PERCENT = 15;

    private const int SCREENSHOT_IMAGES = 8;

    private const array WORK_BLOCKS = [
        ['09:00', '09:20'],
        ['09:25', '10:45'],
        ['10:55', '12:20'],
        ['13:30', '15:10'],
        ['15:20', '16:40'],
        ['16:50', '18:05'],
    ];

    private const array MANUAL_BLOCK = ['18:30', '19:15'];

    private const array SIDEBAR_COLORS = [[49, 46, 129], [15, 23, 42], [76, 29, 149], [6, 78, 59], [30, 58, 138], [124, 45, 18], [19, 78, 74], [59, 7, 100]];

    public function run(): void
    {
        $user = User::query()->where('email', self::EMAIL)->first();

        if (!$user instanceof User || !$user->currentOrganization instanceof Organization) {
            return;
        }

        $organization = $user->currentOrganization;

        $organization->run(function () use ($organization, $user): void {
            $projects = $this->projectsFor($organization, $user);

            if ($projects->isEmpty()) {
                return;
            }

            $images   = $this->screenshotImages($organization, $user);
            $timezone = $user->resolvedTimezone();
            $today    = CarbonImmutable::now($timezone)->startOfDay();

            for ($daysAgo = 0; $daysAgo < self::DAYS_OF_HISTORY; $daysAgo++) {
                $day = $today->subDays($daysAgo);

                if ($day->isWeekend()) {
                    continue;
                }

                $this->seedDay($organization, $user, $day, $projects, $images, $daysAgo % 3 === 1);
            }
        });

        // Bulk inserts skip the model observers, so rebuild the activity summary from the seeded history.
        Artisan::call('activity-summary:backfill', ['--organization' => [$organization->id]]);
    }

    /** @return Collection<int, Project> */
    private function projectsFor(Organization $organization, User $user): Collection
    {
        $memberProjectIds = $user->visibleProjectsIn($organization);

        $projects = Project::query()->active()->whereIn('id', $memberProjectIds)->orderBy('id')->limit(self::MAX_PROJECTS)->get();

        $others = Project::query()
            ->active()
            ->whereNotIn('id', $projects->modelKeys())
            ->orderBy('id')
            ->limit(self::MAX_PROJECTS - $projects->count())
            ->get();

        return $projects->concat($others)->values();
    }

    /**
     * @param Collection<int, Project> $projects
     * @param list<string>             $images
     */
    private function seedDay(Organization $organization, User $user, CarbonImmutable $day, Collection $projects, array $images, bool $withManualEntry): void
    {
        $now = CarbonImmutable::now();

        foreach (self::WORK_BLOCKS as [$from, $to]) {
            $startedAt = $this->at($day, $from)->addMinutes(random_int(0, 5));
            $endedAt   = $this->at($day, $to)->subMinutes(random_int(0, 5));

            if ($endedAt->greaterThan($now) || $this->skips($day, $from) || $this->overlaps($user, $startedAt, $endedAt)) {
                continue;
            }

            $project = $this->weightedProject($projects);
            $task    = Task::query()->forProject($project)->inRandomOrder()->first();

            if (!$task instanceof Task) {
                continue;
            }

            $entry = $this->createEntry($user, $project, $task->id, $startedAt, $endedAt);

            $this->seedTracking($organization, $entry, $task, $images);
        }

        if ($withManualEntry) {
            $this->seedManualEntry($user, $day, $projects);
        }
    }

    /** @param Collection<int, Project> $projects */
    private function seedManualEntry(User $user, CarbonImmutable $day, Collection $projects): void
    {
        [$from, $to] = self::MANUAL_BLOCK;

        $startedAt = $this->at($day, $from);
        $endedAt   = $this->at($day, $to);

        if ($endedAt->greaterThan(CarbonImmutable::now()) || $this->overlaps($user, $startedAt, $endedAt)) {
            return;
        }

        $project = $projects->first();

        if (!$project instanceof Project) {
            return;
        }

        $entry = $this->createEntry($user, $project, null, $startedAt, $endedAt, ['manually_adjusted_at' => $endedAt->utc()]);

        TimeEntryAdjustment::factory()->forUser($user->id)->created()->create([
            'time_entry_id' => $entry->id,
            'reason'        => 'Client call outside the tracker',
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function createEntry(User $user, Project $project, ?int $taskId, CarbonImmutable $startedAt, CarbonImmutable $endedAt, array $attributes = []): TimeEntry
    {
        $seconds = (int) $startedAt->diffInSeconds($endedAt);

        return TimeEntry::factory()->forUser($user->id)->forProject($project)->create([
            'task_id'          => $taskId,
            'started_at'       => $startedAt->utc(),
            'ended_at'         => $endedAt->utc(),
            'captured_seconds' => $seconds,
            'tracked_seconds'  => $seconds,
            ...$attributes,
        ]);
    }

    /** @param list<string> $images */
    private function seedTracking(Organization $organization, TimeEntry $entry, Task $task, array $images): void
    {
        /** @var Carbon $endedAt */
        $endedAt = $entry->ended_at;

        $session = TrackingSession::factory()->create([
            'user_id'          => $entry->user_id,
            'task_id'          => $task->id,
            'started_at'       => $entry->started_at,
            'duration_seconds' => $entry->tracked_seconds,
            'status'           => TrackingSessionStatus::Paused,
        ]);

        $period = TrackingSessionPeriod::factory()->create([
            'tracking_session_id' => $session->id,
            'time_entry_id'       => $entry->id,
            'started_at'          => $entry->started_at,
            'ended_at'            => $endedAt,
        ]);

        $samples = $this->seedActivities($organization, $session, CarbonImmutable::instance($entry->started_at), CarbonImmutable::instance($endedAt));

        $this->seedScreenshots($entry, $period, $samples, $images);
    }

    /** @return list<array{capturedAt: CarbonImmutable, mouse: int, keyboard: int}> */
    private function seedActivities(Organization $organization, TrackingSession $session, CarbonImmutable $startedAt, CarbonImmutable $endedAt): array
    {
        $samples = [];
        $rows    = [];
        $now     = now();

        for ($capturedAt = $startedAt->addSeconds(self::ACTIVITY_SAMPLE_SECONDS); $capturedAt->lessThanOrEqualTo($endedAt); $capturedAt = $capturedAt->addSeconds(self::ACTIVITY_SAMPLE_SECONDS)) {
            $idle     = random_int(1, 100) <= self::IDLE_SAMPLE_PERCENT;
            $mouse    = $idle ? 0 : random_int(20, 95);
            $keyboard = $idle ? 0 : random_int(10, 90);

            $samples[] = ['capturedAt' => $capturedAt, 'mouse' => $mouse, 'keyboard' => $keyboard];
            $rows[]    = [
                'organization_id'           => $organization->id,
                'tracking_session_id'       => $session->id,
                'mouse_activity_percent'    => $mouse,
                'keyboard_activity_percent' => $keyboard,
                'captured_at'               => $capturedAt->utc()->format('Y-m-d H:i:s'),
                'created_at'                => $now,
                'updated_at'                => $now,
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            Activity::query()->insert($chunk);
        }

        return $samples;
    }

    /**
     * @param list<array{capturedAt: CarbonImmutable, mouse: int, keyboard: int}> $samples
     * @param list<string>                                                         $images
     */
    private function seedScreenshots(TimeEntry $entry, TrackingSessionPeriod $period, array $samples, array $images): void
    {
        $startedAt = CarbonImmutable::instance($entry->started_at);
        $captures  = intdiv($entry->tracked_seconds, self::SCREENSHOT_INTERVAL_SECONDS);

        for ($capture = 1; $capture <= $captures; $capture++) {
            $capturedAt = $startedAt->addSeconds($capture * self::SCREENSHOT_INTERVAL_SECONDS - random_int(0, 120));
            $window     = array_filter(
                $samples,
                fn(array $sample) => $sample['capturedAt']->greaterThan($capturedAt->subSeconds(self::SCREENSHOT_INTERVAL_SECONDS))
                    && $sample['capturedAt']->lessThanOrEqualTo($capturedAt),
            );

            $mouse    = $window === [] ? 0 : (int) round(array_sum(array_column($window, 'mouse')) / count($window));
            $keyboard = $window === [] ? 0 : (int) round(array_sum(array_column($window, 'keyboard')) / count($window));

            Screenshot::factory()->lasting(self::SCREENSHOT_INTERVAL_SECONDS)->create([
                'time_entry_id'              => $entry->id,
                'tracking_session_period_id' => $period->id,
                'captured_at'                => $capturedAt->utc(),
                'display_index'              => 1,
                'mouse_activity_percent'     => $mouse,
                'keyboard_activity_percent'  => $keyboard,
                'disk'                       => config('filesystems.default'),
                'path'                       => $images[$capture % count($images)],
            ]);
        }
    }

    /** @return list<string> */
    private function screenshotImages(Organization $organization, User $user): array
    {
        $disk  = Storage::disk(config('filesystems.default'));
        $paths = [];

        for ($image = 1; $image <= self::SCREENSHOT_IMAGES; $image++) {
            $path = sprintf('%s/screenshot/%d-%s/seed-%d.jpg', $organization->slug, $user->id, Str::slug($user->name), $image);

            if (!$disk->exists($path)) {
                $disk->put($path, $this->fakeScreenshot(self::SIDEBAR_COLORS[($image - 1) % count(self::SIDEBAR_COLORS)], $image % 2 === 0));
            }

            $paths[] = $path;
        }

        return $paths;
    }

    /** @param array{int<0, 255>, int<0, 255>, int<0, 255>} $sidebarColor */
    private function fakeScreenshot(array $sidebarColor, bool $darkContent): string
    {
        $image = imagecreatetruecolor(1280, 800);

        if (!$image instanceof GdImage) {
            throw new RuntimeException('Unable to create the seed screenshot image.');
        }

        $background = $this->color($image, $darkContent ? [30, 41, 59] : [248, 250, 252]);
        $surface    = $this->color($image, $darkContent ? [51, 65, 85] : [255, 255, 255]);
        $line       = $this->color($image, $darkContent ? [100, 116, 139] : [203, 213, 225]);
        $accent     = $this->color($image, [99, 102, 241]);

        imagefilledrectangle($image, 0, 0, 1279, 799, $background);
        imagefilledrectangle($image, 0, 0, 239, 799, $this->color($image, $sidebarColor));
        imagefilledrectangle($image, 240, 0, 1279, 55, $surface);

        for ($item = 0; $item < 9; $item++) {
            imagefilledrectangle($image, 24, 96 + $item * 44, 24 + random_int(90, 180), 106 + $item * 44, $this->color($image, [199, 210, 254]));
        }

        for ($card = 0; $card < 3; $card++) {
            $left = 272 + $card * 330;
            imagefilledrectangle($image, $left, 88, $left + 306, 248, $surface);
            imagefilledrectangle($image, $left + 20, 116, $left + 120, 132, $accent);

            for ($row = 0; $row < 4; $row++) {
                imagefilledrectangle($image, $left + 20, 156 + $row * 20, $left + random_int(140, 280), 164 + $row * 20, $line);
            }
        }

        imagefilledrectangle($image, 272, 280, 1238, 760, $surface);

        $points = [];

        for ($step = 0; $step <= 12; $step++) {
            $points[] = 300 + $step * 76;
            $points[] = random_int(360, 560);
        }

        imagesetthickness($image, 4);
        imageopenpolygon($image, $points, $accent);

        for ($row = 0; $row < 5; $row++) {
            imagefilledrectangle($image, 300, 610 + $row * 26, 300 + random_int(380, 900), 620 + $row * 26, $line);
        }

        ob_start();
        imagejpeg($image, null, 72);

        return (string) ob_get_clean();
    }

    /** @param array{int<0, 255>, int<0, 255>, int<0, 255>} $rgb */
    private function color(GdImage $image, array $rgb): int
    {
        $color = imagecolorallocate($image, ...$rgb);

        if ($color === false) {
            throw new RuntimeException('Unable to allocate a seed screenshot color.');
        }

        return $color;
    }

    /** @param Collection<int, Project> $projects */
    private function weightedProject(Collection $projects): Project
    {
        $weights = array_slice(self::PROJECT_WEIGHTS, 0, $projects->count());
        $roll    = random_int(1, (int) array_sum($weights));

        foreach ($weights as $index => $weight) {
            $roll -= $weight;

            if ($roll <= 0) {
                return $projects->get($index) ?? $projects->firstOrFail();
            }
        }

        return $projects->firstOrFail();
    }

    private function skips(CarbonImmutable $day, string $from): bool
    {
        return crc32($day->toDateString() . $from) % 100 < self::SKIPPED_BLOCK_PERCENT;
    }

    private function overlaps(User $user, CarbonImmutable $startedAt, CarbonImmutable $endedAt): bool
    {
        return TimeEntry::query()->where('user_id', $user->id)->overlapping($startedAt->utc(), $endedAt->utc())->exists();
    }

    private function at(CarbonImmutable $day, string $time): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d H:i', $day->toDateString() . ' ' . $time, $day->getTimezone());
    }
}
