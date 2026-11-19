<?php

declare(strict_types = 1);

namespace Database\Seeders;

use App\Enums\TimeEntrySource;
use App\Enums\TrackingSessionStatus;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;

class LargeOrganizationSeeder extends Seeder
{
    private const string NAME = 'Acme Load Test';

    private const string OWNER_EMAIL = 'dev@devsquad.com';

    private const int PEOPLE = 300;

    private const int PROJECTS = 20;

    private const int TASKS_PER_PROJECT = 3;

    private const int HISTORY_DAYS = 365;

    private const int CHUNK = 2_000;

    private const int SESSIONS_PER_SAMPLE_BATCH = 2_000;

    private Randomizer $random;

    public function run(): void
    {
        DB::disableQueryLog();

        if (Organization::query()->where('name', self::NAME)->exists()) {
            $this->command->warn('"' . self::NAME . '" already exists; delete it before seeding again.');

            return;
        }

        $this->random = new Randomizer(new Mt19937(279));

        $organization = Organization::factory()->create(['name' => self::NAME]);
        $owner        = User::query()->where('email', self::OWNER_EMAIL)->first();

        if ($owner instanceof User) {
            $organization->users()->attach($owner, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::OWNER)]);
        }

        $memberIds = $this->members($organization);
        $tasks     = $this->projects($organization);

        $organization->run(function () use ($organization, $memberIds, $tasks): void {
            $this->history($organization, $memberIds, $this->attachProjects($organization, $memberIds, $tasks));
        });

        $this->samples($organization);

        // Bulk inserts skip the model observers, so rebuild the activity summary from the seeded history.
        Artisan::call('activity-summary:backfill', ['--organization' => [$organization->id]]);

        $this->command->info('Seeded "' . self::NAME . '" (' . $organization->slug . ').');
    }

    /** @return list<int> */
    private function members(Organization $organization): array
    {
        $this->command->info('Creating ' . self::PEOPLE . ' people…');

        $members = User::factory()->count(self::PEOPLE)->create();
        $roles   = [
            DefaultOrganizationRoles::ADMIN   => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN),
            DefaultOrganizationRoles::MANAGER => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER),
            DefaultOrganizationRoles::MEMBER  => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER),
        ];

        $now  = now();
        $rows = $members->values()->map(fn(User $member, int $index) => [
            'organization_id' => $organization->id,
            'user_id'         => $member->id,
            'role_id'         => match (true) {
                $index < 5  => $roles[DefaultOrganizationRoles::ADMIN],
                $index < 20 => $roles[DefaultOrganizationRoles::MANAGER],
                default     => $roles[DefaultOrganizationRoles::MEMBER],
            },
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();

        DB::table('organization_user')->insert($rows);

        return array_values(array_map(fn(User $member): int => $member->id, $members->all()));
    }

    /** @return list<array{project: int, task: int}> */
    private function projects(Organization $organization): array
    {
        return $organization->run(function (): array {
            $tasks = [];

            for ($index = 1; $index <= self::PROJECTS; $index++) {
                $project = Project::factory()->create(['name' => "Load project {$index}"]);

                for ($taskIndex = 1; $taskIndex <= self::TASKS_PER_PROJECT; $taskIndex++) {
                    $task    = Task::factory()->create(['project_id' => $project->id, 'title' => "Load task {$index}.{$taskIndex}"]);
                    $tasks[] = ['project' => $project->id, 'task' => $task->id];
                }
            }

            return $tasks;
        });
    }

    /**
     * @param list<int> $memberIds
     * @param list<array{project: int, task: int}> $tasks
     * @return array<int, list<array{project: int, task: int}>>
     */
    private function attachProjects(Organization $organization, array $memberIds, array $tasks): array
    {
        if ($tasks === []) {
            return [];
        }

        $assignments = [];
        $rows        = [];
        $now         = now();

        foreach ($memberIds as $userId) {
            $picked = array_map(fn(int $key) => $tasks[$key], (array) $this->random->pickArrayKeys($tasks, $this->random->getInt(2, 4)));

            $assignments[$userId] = $picked;

            foreach (array_unique(array_column($picked, 'project')) as $projectId) {
                $rows[] = ['organization_id' => $organization->id, 'project_id' => $projectId, 'user_id' => $userId, 'created_at' => $now, 'updated_at' => $now];
            }
        }

        DB::table('project_user')->insertOrIgnore($rows);

        return $assignments;
    }

    /**
     * @param list<int> $memberIds
     * @param array<int, list<array{project: int, task: int}>> $assignments
     */
    private function history(Organization $organization, array $memberIds, array $assignments): void
    {
        $this->command->info('Creating time entries and tracking sessions…');

        $today    = CarbonImmutable::now('UTC')->startOfDay();
        $now      = CarbonImmutable::now('UTC');
        $stamp    = $now->format('Y-m-d H:i:s.v');
        $entries  = [];
        $sessions = [];

        foreach ($memberIds as $userId) {
            for ($daysAgo = self::HISTORY_DAYS - 1; $daysAgo >= 0; $daysAgo--) {
                $day = $today->subDays($daysAgo);

                if ($day->isWeekend() ? $this->random->getInt(1, 20) !== 1 : $this->random->getInt(1, 25) === 1) {
                    continue;
                }

                if (!$day->isWeekend() && $this->random->getInt(1, 20) === 1) {
                    $entries[] = $this->entry($organization, $userId, null, $day->setTime(9, 0), 480, TimeEntrySource::Pto, $stamp);

                    continue;
                }

                $start   = $day->setTime($this->random->getInt(7, 10), $this->random->getInt(0, 59));
                $minutes = $day->isWeekend() ? $this->random->getInt(60, 180) : $this->random->getInt(400, 520);
                $morning = min($minutes, $this->random->getInt(180, 260));
                $blocks  = [[$start, $morning], [$start->addMinutes($morning + $this->random->getInt(30, 75)), $minutes - $morning]];

                foreach ($blocks as [$from, $length]) {
                    $length = min($length, (int) $from->diffInMinutes($now, false));

                    if ($length < 10) {
                        continue;
                    }

                    $task     = $assignments[$userId][$this->random->getInt(0, count($assignments[$userId]) - 1)];
                    $isManual = $this->random->getInt(1, 25) === 1;

                    $entries[] = $this->entry($organization, $userId, $task, $from, $length, $isManual ? TimeEntrySource::Manual : TimeEntrySource::Tracked, $stamp);

                    if (!$isManual) {
                        $sessions[] = [
                            'organization_id'   => $organization->id,
                            'client_session_id' => (string) Str::uuid(),
                            'user_id'           => $userId,
                            'task_id'           => $task['task'],
                            'started_at'        => $from->format('Y-m-d H:i:s.v'),
                            'duration_seconds'  => $length * 60,
                            'status'            => TrackingSessionStatus::Paused->value,
                            'created_at'        => $stamp,
                            'updated_at'        => $stamp,
                        ];
                    }
                }

                $this->flush('time_entries', $entries);
                $this->flush('tracking_sessions', $sessions);
            }
        }

        $this->flush('time_entries', $entries, force: true);
        $this->flush('tracking_sessions', $sessions, force: true);
    }

    /**
     * @param ?array{project: int, task: int} $task
     * @return array<string, mixed>
     */
    private function entry(Organization $organization, int $userId, ?array $task, CarbonImmutable $from, int $minutes, TimeEntrySource $source, string $stamp): array
    {
        return [
            'organization_id'      => $organization->id,
            'project_id'           => $task['project'] ?? null,
            'task_id'              => $task['task'] ?? null,
            'source'               => $source->value,
            'user_id'              => $userId,
            'started_at'           => $from->format('Y-m-d H:i:s.v'),
            'ended_at'             => $from->addMinutes($minutes)->format('Y-m-d H:i:s.v'),
            'captured_seconds'     => $minutes * 60,
            'tracked_seconds'      => $minutes * 60,
            'manually_adjusted_at' => $source === TimeEntrySource::Tracked ? null : $stamp,
            'created_at'           => $stamp,
            'updated_at'           => $stamp,
        ];
    }

    /** @param list<array<string, mixed>> $rows */
    private function flush(string $table, array &$rows, bool $force = false): void
    {
        if ($rows === [] || (!$force && count($rows) < self::CHUNK)) {
            return;
        }

        DB::table($table)->insert($rows);
        $rows = [];
    }

    private function samples(Organization $organization): void
    {
        [$first, $last] = array_values((array) DB::table('tracking_sessions')
            ->where('organization_id', $organization->id)
            ->selectRaw('MIN(id) as first_id, MAX(id) as last_id')
            ->first());

        $this->command->info('Generating activity samples…');

        for ($from = (int) $first; $from <= (int) $last; $from += self::SESSIONS_PER_SAMPLE_BATCH) {
            DB::insert(
                'INSERT INTO activities (organization_id, tracking_session_id, mouse_activity_percent, keyboard_activity_percent, keystrokes, mouse_movements, captured_at, created_at, updated_at)
                WITH RECURSIVE minutes (n) AS (SELECT 0 UNION ALL SELECT n + 1 FROM minutes WHERE n < 599)
                SELECT organization_id, id, peak, FLOOR(RAND() * (peak + 1)), FLOOR(RAND() * 300), FLOOR(RAND() * 600), captured_at, NOW(), NOW()
                FROM (
                    SELECT sessions.organization_id, sessions.id, sessions.started_at + INTERVAL minutes.n MINUTE as captured_at,
                        CASE WHEN RAND() < 0.1 THEN 0 ELSE LEAST(100, GREATEST(1, 45 + (sessions.user_id * 37) % 41 + FLOOR(RAND() * 31) - 15)) END as peak
                    FROM tracking_sessions sessions
                    INNER JOIN minutes ON minutes.n < sessions.duration_seconds DIV 60
                    WHERE sessions.organization_id = ? AND sessions.id >= ? AND sessions.id < ?
                ) samples',
                [$organization->id, $from, $from + self::SESSIONS_PER_SAMPLE_BATCH],
            );

            $this->command->getOutput()->write('.');
        }

        $this->command->newLine();
    }
}
