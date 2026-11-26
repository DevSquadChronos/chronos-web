<?php

declare(strict_types = 1);

namespace Database\Seeders;

use App\Enums\TimeEntrySource;
use App\Enums\TrackingSessionStatus;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;

class ReportsOverviewSeeder extends Seeder
{
    private const string EMAIL = 'dev@devsquad.com';

    private const string PROJECT_NAME = 'Reports demo';

    private const int HISTORY_DAYS = 77;

    private const int DENSE_DAYS = 14;

    private const int SPARSE_SAMPLE_MINUTES = 20;

    private const int IDLE_SAMPLE_PERCENT = 10;

    private const int CHUNK = 2000;

    private const array PERSONAS = ['steady', 'long', 'short', 'gappy', 'steady', 'weekend', 'manual', 'part-time', 'low-activity', 'steady'];

    private const array PTO_MEMBER_INDEXES = [1, 4, 8];

    /** @var list<array<string, mixed>> */
    private array $activities = [];

    private Randomizer $random;

    public function run(): void
    {
        $owner = User::query()->where('email', self::EMAIL)->first();

        if (!$owner instanceof User || !$owner->currentOrganization instanceof Organization) {
            return;
        }

        $organization = $owner->currentOrganization;

        $organization->run(function () use ($organization, $owner): void {
            $project = Project::query()->where('name', self::PROJECT_NAME)->first() ?? Project::factory()->create(['name' => self::PROJECT_NAME]);
            $task    = Task::query()->where('project_id', $project->id)->first() ?? Task::factory()->create(['project_id' => $project->id, 'title' => 'Reports demo work']);

            $this->clear($project);
            $this->random = new Randomizer(new Mt19937(229));

            $memberIds = $organization->users()->wherePivotNull('deactivated_at')->orderBy('users.id')->pluck('users.id')->all();
            $this->attach($organization, $project, $memberIds);

            $timezone = $owner->resolvedTimezone();
            $today    = CarbonImmutable::now($timezone)->startOfDay();
            $since    = $today->subDays(self::HISTORY_DAYS);
            $ptoDay   = $today->startOfWeek(CarbonInterface::MONDAY)->subWeek()->addDays(2);
            $ptoUsers = array_values(array_intersect_key($memberIds, array_flip(self::PTO_MEMBER_INDEXES)));

            $this->clearPto($ptoUsers, $since);

            $busy    = $this->busyDays($memberIds, $since, $timezone);
            $entries = [];

            foreach ($memberIds as $index => $userId) {
                $persona = self::PERSONAS[$index % count(self::PERSONAS)];
                $usual   = $this->random->getInt(60, 85);

                for ($daysAgo = self::HISTORY_DAYS - 1; $daysAgo >= 0; $daysAgo--) {
                    $day     = $today->subDays($daysAgo);
                    $minutes = $this->minutesFor($persona, $day);

                    if (isset($busy[$userId][$day->toDateString()])) {
                        continue;
                    }

                    if (in_array($userId, $ptoUsers, true) && $day->equalTo($ptoDay)) {
                        $entries[] = $this->pto($organization, $userId, $day);

                        continue;
                    }

                    if ($minutes === 0) {
                        continue;
                    }

                    $isDense  = $daysAgo < self::DENSE_DAYS;
                    $activity = $persona === 'low-activity' && $isDense && $day->isWednesday() ? $usual - 30 : $usual + $this->random->getInt(-5, 5);
                    $isManual = $persona === 'manual' ? $this->random->getInt(1, 3) === 1 : $this->random->getInt(1, 25) === 1;

                    array_push($entries, ...$this->day($organization, $userId, $project->id, $task->id, $day, $minutes, $activity, $isManual, $isDense));
                }
            }

            foreach (array_chunk($entries, self::CHUNK) as $chunk) {
                TimeEntry::query()->insert($chunk);
            }

            $this->flushActivities();
        });

        // Bulk inserts skip the model observers, so rebuild the activity summary from the seeded history.
        Artisan::call('activity-summary:backfill', ['--organization' => [$organization->id]]);
    }

    private function minutesFor(string $persona, CarbonImmutable $day): int
    {
        $isWeekend = $day->isWeekend();

        return match ($persona) {
            'long'      => $isWeekend ? 0 : $this->random->getInt(515, 600),
            'short'     => $isWeekend ? 0 : ($this->random->getInt(1, 3) === 1 ? $this->random->getInt(150, 330) : $this->random->getInt(400, 470)),
            'gappy'     => $isWeekend || $this->random->getInt(1, 3) === 1 ? 0 : $this->random->getInt(440, 500),
            'weekend'   => $isWeekend ? ($this->random->getInt(1, 2) === 1 ? $this->random->getInt(60, 200) : 0) : $this->random->getInt(430, 490),
            'part-time' => $isWeekend || $day->isFriday() ? 0 : $this->random->getInt(210, 300),
            default     => $isWeekend ? 0 : $this->random->getInt(445, 500),
        };
    }

    /** @return list<array<string, mixed>> */
    private function day(Organization $organization, int $userId, int $projectId, int $taskId, CarbonImmutable $day, int $minutes, int $activity, bool $isManual, bool $isDense): array
    {
        $now     = CarbonImmutable::now();
        $start   = $day->setTime(9, $this->random->getInt(0, 30));
        $morning = min($minutes, 240);
        $blocks  = [[$start, $morning]];

        if ($minutes > $morning) {
            $blocks[] = [$start->addMinutes($morning + 60), $minutes - $morning];
        }

        $sessionId = null;
        $rows      = [];

        foreach ($blocks as $index => [$from, $length]) {
            $to = $from->addMinutes($length)->min($now);

            if ($from->diffInMinutes($to, false) < 10) {
                continue;
            }

            $seconds       = (int) $from->diffInSeconds($to);
            $isLast        = $index === array_key_last($blocks);
            $isManualBlock = $isManual && $isLast;

            $rows[] = [
                'organization_id'      => $organization->id,
                'project_id'           => $projectId,
                'task_id'              => $taskId,
                'source'               => $isManualBlock ? TimeEntrySource::Manual->value : TimeEntrySource::Tracked->value,
                'user_id'              => $userId,
                'started_at'           => $from->utc()->format('Y-m-d H:i:s.v'),
                'ended_at'             => $to->utc()->format('Y-m-d H:i:s.v'),
                'captured_seconds'     => $seconds,
                'tracked_seconds'      => $seconds,
                'manually_adjusted_at' => $isManualBlock ? $to->utc()->format('Y-m-d H:i:s.v') : null,
                'created_at'           => $now->format('Y-m-d H:i:s.v'),
                'updated_at'           => $now->format('Y-m-d H:i:s.v'),
            ];

            if ($isManualBlock) {
                continue;
            }

            $sessionId ??= TrackingSession::query()->insertGetId([
                'organization_id'   => $organization->id,
                'client_session_id' => (string) Str::uuid(),
                'user_id'           => $userId,
                'task_id'           => $taskId,
                'started_at'        => $from->utc()->format('Y-m-d H:i:s.v'),
                'duration_seconds'  => $minutes * 60,
                'status'            => TrackingSessionStatus::Paused->value,
                'created_at'        => $now->format('Y-m-d H:i:s.v'),
                'updated_at'        => $now->format('Y-m-d H:i:s.v'),
            ]);

            $this->samples($organization, (int) $sessionId, $from, intdiv($seconds, 60), $activity, $isDense);
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private function pto(Organization $organization, int $userId, CarbonImmutable $day): array
    {
        $now   = CarbonImmutable::now()->format('Y-m-d H:i:s.v');
        $start = $day->setTime(9, 0);

        return [
            'organization_id'      => $organization->id,
            'project_id'           => null,
            'task_id'              => null,
            'source'               => TimeEntrySource::Pto->value,
            'user_id'              => $userId,
            'started_at'           => $start->utc()->format('Y-m-d H:i:s.v'),
            'ended_at'             => $start->addHours(8)->utc()->format('Y-m-d H:i:s.v'),
            'captured_seconds'     => 28_800,
            'tracked_seconds'      => 28_800,
            'manually_adjusted_at' => $now,
            'created_at'           => $now,
            'updated_at'           => $now,
        ];
    }

    private function samples(Organization $organization, int $sessionId, CarbonImmutable $from, int $minutes, int $activity, bool $isDense): void
    {
        $step = $isDense ? 1 : self::SPARSE_SAMPLE_MINUTES;
        $now  = CarbonImmutable::now()->format('Y-m-d H:i:s');

        for ($minute = 0; $minute < $minutes; $minute += $step) {
            $isIdle = $this->random->getInt(1, 100) <= self::IDLE_SAMPLE_PERCENT;
            $peak   = $isIdle ? 0 : max(1, min(100, $activity + $this->random->getInt(-15, 15)));

            $this->activities[] = [
                'organization_id'           => $organization->id,
                'tracking_session_id'       => $sessionId,
                'mouse_activity_percent'    => $peak,
                'keyboard_activity_percent' => $this->random->getInt(0, $peak),
                'captured_at'               => $from->addMinutes($minute)->utc()->format('Y-m-d H:i:s'),
                'created_at'                => $now,
                'updated_at'                => $now,
            ];

            if (count($this->activities) >= self::CHUNK) {
                $this->flushActivities();
            }
        }
    }

    private function flushActivities(): void
    {
        if ($this->activities !== []) {
            Activity::query()->insert($this->activities);
        }

        $this->activities = [];
    }

    private function clear(Project $project): void
    {
        $sessionIds = TrackingSession::query()->where('task_id', Task::query()->where('project_id', $project->id)->value('id'))->pluck('id');

        foreach ($sessionIds->chunk(1000) as $chunk) {
            Activity::query()->whereIn('tracking_session_id', $chunk)->delete();
            TrackingSession::query()->whereIn('id', $chunk)->delete();
        }

        TimeEntry::withTrashed()->where('project_id', $project->id)->forceDelete();
    }

    /** @param list<int> $userIds */
    private function clearPto(array $userIds, CarbonImmutable $since): void
    {
        TimeEntry::withTrashed()
            ->whereIn('user_id', $userIds)
            ->where('source', TimeEntrySource::Pto->value)
            ->where('started_at', '>=', $since->utc()->format('Y-m-d H:i:s.v'))
            ->forceDelete();
    }

    /** @param array<int, int> $memberIds */
    private function attach(Organization $organization, Project $project, array $memberIds): void
    {
        DB::table('project_user')->insertOrIgnore(array_map(fn(int $userId) => [
            'organization_id' => $organization->id,
            'project_id'      => $project->id,
            'user_id'         => $userId,
            'created_at'      => now(),
            'updated_at'      => now(),
        ], $memberIds));
    }

    /**
     * @param array<int, int> $memberIds
     * @return array<int, array<string, true>>
     */
    private function busyDays(array $memberIds, CarbonImmutable $since, string $timezone): array
    {
        $busy = [];

        TimeEntry::query()
            ->whereIn('user_id', $memberIds)
            ->where('started_at', '>=', $since->utc()->format('Y-m-d H:i:s.v'))
            ->get(['user_id', 'started_at'])
            ->each(function (TimeEntry $entry) use (&$busy, $timezone): void {
                $busy[$entry->user_id][$entry->started_at->setTimezone($timezone)->toDateString()] = true;
            });

        return $busy;
    }
}
