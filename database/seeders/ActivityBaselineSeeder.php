<?php

declare(strict_types = 1);

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Seeds the people behind the DTT-232 Activity baseline scenarios: 8 weeks of steady history, then this week with the
 * patterns each case needs. Open Reports → Activity baseline → This week as dev@devsquad.com. Safe to run again.
 */
class ActivityBaselineSeeder extends Seeder
{
    private const string OWNER_EMAIL = 'dev@devsquad.com';

    private const int HISTORY_WEEKS = 8;

    /** How far below the higher input the other one sits, minute after minute (typing vs. pointing). */
    private const array INPUT_GAPS = [12, 30, 5, 21, 40, 17];

    /** Local working hours this week: [start, minutes]. */
    private const array WEEK_SCHEDULE = [['09:00', 180], ['13:00', 240]];

    /** Local working hours on history days: [start, minutes]. */
    private const array HISTORY_SCHEDULE = [['09:00', 180], ['13:00', 120]];

    /**
     * One person per scenario. `changes` are [weekday (0 = Monday), local start, minutes, activity] stretches this week.
     *
     * @var array<string, array{name: string, timezone: ?string, usual: int, week: ?int, historyDays: int, changes: list<array{int, string, int, int}>}>
     */
    private const array PEOPLE = [
        // Two stretches on the same day (2 flagged periods) plus a 10-minute coffee break that is too short to flag, in the person's own timezone.
        'mia' => ['name' => 'Mia Lee', 'timezone' => 'America/Sao_Paulo', 'usual' => 70, 'week' => 70, 'historyDays' => 40, 'changes' => [[1, '09:00', 60, 30], [1, '13:10', 100, 35], [2, '11:40', 10, 20]]],
        // The whole week at 60: the week is left out of the usual level (70), so every stretch is flagged.
        'gabriel' => ['name' => 'Gabriel Lima', 'timezone' => null, 'usual' => 70, 'week' => 60, 'historyDays' => 40, 'changes' => []],
        // 62 against a usual 70: "8% below usual", but 62 is the edge of the normal range, so nothing is flagged.
        'carla' => ['name' => 'Carla Dias', 'timezone' => null, 'usual' => 70, 'week' => 62, 'historyDays' => 40, 'changes' => []],
        // 71 against a usual 70: "In range" and the "No periods outside the normal range" empty state.
        'bruno' => ['name' => 'Bruno Costa', 'timezone' => null, 'usual' => 70, 'week' => 71, 'historyDays' => 40, 'changes' => []],
        // Slightly above usual overall plus one stretch at 90: "N% above usual" and an "above" flagged period.
        'diego' => ['name' => 'Diego Alves', 'timezone' => null, 'usual' => 60, 'week' => 66, 'historyDays' => 40, 'changes' => [[2, '10:00', 60, 90]]],
        // Only 5 tracked days in the 8 weeks before: "No baseline" and nothing flagged.
        'eva' => ['name' => 'Eva Rocha', 'timezone' => null, 'usual' => 70, 'week' => 50, 'historyDays' => 5, 'changes' => []],
        // A baseline but only manual time this week: no activity instead of "0% below usual".
        'helena' => ['name' => 'Helena Martins', 'timezone' => null, 'usual' => 70, 'week' => null, 'historyDays' => 40, 'changes' => []],
    ];

    public function run(): void
    {
        $owner        = User::query()->where('email', self::OWNER_EMAIL)->first();
        $organization = $owner?->currentOrganization;

        if (!$organization instanceof Organization) {
            return;
        }

        $organization->run(function () use ($organization): void {
            $project = Project::query()->active()->orderBy('id')->first() ?? Project::factory()->create(['name' => 'Activity baseline demo']);
            $task    = Task::query()->where('project_id', $project->id)->where('title', 'Activity baseline demo')->first()
                ?? Task::factory()->create(['project_id' => $project->id, 'title' => 'Activity baseline demo']);

            foreach (self::PEOPLE as $key => $person) {
                $this->seedPerson($organization, $project, $task, $key, $person);
            }
        });

        $this->command?->info('Activity baseline: open Reports → Activity baseline → This week as ' . self::OWNER_EMAIL . '.');
    }

    /** @param array{name: string, timezone: ?string, usual: int, week: ?int, historyDays: int, changes: list<array{int, string, int, int}>} $person */
    private function seedPerson(Organization $organization, Project $project, Task $task, string $key, array $person): void
    {
        $user = $this->member($organization, $project, $key, $person);
        $this->forget($user);

        $timezone = $user->resolvedTimezone();
        $monday   = CarbonImmutable::now($timezone)->startOfWeek();
        $session  = TrackingSession::factory()->startedBy($user)->create(['task_id' => $task->id, 'started_at' => $monday->subWeeks(self::HISTORY_WEEKS)]);

        foreach ($this->historyDays($monday, $person['historyDays']) as $day) {
            $this->work($user, $session, $project, $task, $day, self::HISTORY_SCHEDULE, fn(): int => $person['usual']);
        }

        for ($day = $monday; $day->lessThanOrEqualTo(CarbonImmutable::now($timezone)) && !$day->isWeekend(); $day = $day->addDay()) {
            if ($person['week'] === null) {
                $this->timeEntry($user, $project, $task, $day->setTimeFromTimeString('10:00'), 7200);

                continue;
            }

            $weekday = $monday->diffInDays($day);
            $this->work($user, $session, $project, $task, $day, self::WEEK_SCHEDULE, fn(CarbonImmutable $minute): int => $this->activityAt($person, (int) $weekday, $minute));
        }
    }

    /** @param array{name: string, timezone: ?string} $person */
    private function member(Organization $organization, Project $project, string $key, array $person): User
    {
        $user = User::query()->firstOrCreate(
            ['email' => "baseline.{$key}@example.com"],
            ['name' => $person['name'], 'password' => Hash::make('password'), 'email_verified_at' => now()],
        );
        $user->forceFill(['timezone' => $person['timezone']])->save();

        if (!$organization->users()->whereKey($user->id)->exists()) {
            $organization->users()->attach($user, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
        }

        DB::table('project_user')->insertOrIgnore([
            'organization_id' => $organization->id,
            'project_id'      => $project->id,
            'user_id'         => $user->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return $user;
    }

    /**
     * Removes what an earlier run seeded for this person, so the dates follow the current week.
     */
    private function forget(User $user): void
    {
        $sessionIds = TrackingSession::query()->where('user_id', $user->id)->pluck('id');

        DB::table('activities')->whereIn('tracking_session_id', $sessionIds)->delete();
        TrackingSession::query()->whereIn('id', $sessionIds)->delete();
        TimeEntry::query()->where('user_id', $user->id)->forceDelete();
    }

    /** @return list<CarbonImmutable> the most recent `$count` weekdays before `$monday`, within the 8 weeks */
    private function historyDays(CarbonImmutable $monday, int $count): array
    {
        $days = [];

        for ($day = $monday->subDay(); count($days) < $count && $day->greaterThanOrEqualTo($monday->subWeeks(self::HISTORY_WEEKS)); $day = $day->subDay()) {
            if (!$day->isWeekend()) {
                $days[] = $day;
            }
        }

        return $days;
    }

    /** @param array{week: ?int, changes: list<array{int, string, int, int}>} $person */
    private function activityAt(array $person, int $weekday, CarbonImmutable $minute): int
    {
        foreach ($person['changes'] as [$changeDay, $from, $minutes, $activity]) {
            $start = $minute->setTimeFromTimeString($from);

            if ($changeDay === $weekday && $minute->greaterThanOrEqualTo($start) && $minute->lessThan($start->addMinutes($minutes))) {
                return $activity;
            }
        }

        return (int) $person['week'];
    }

    /**
     * One time entry and its per-minute activity rows for each block of the schedule, skipping minutes that have not happened yet.
     *
     * @param list<array{string, int}> $schedule
     * @param callable(CarbonImmutable): int $activityAt
     */
    private function work(User $user, TrackingSession $session, Project $project, Task $task, CarbonImmutable $day, array $schedule, callable $activityAt): void
    {
        $now = CarbonImmutable::now();

        foreach ($schedule as [$from, $minutes]) {
            $start = $day->setTimeFromTimeString($from);
            $rows  = [];

            for ($offset = 0; $offset < $minutes; $offset++) {
                $minute = $start->addMinutes($offset);

                if ($minute->greaterThan($now)) {
                    break;
                }

                [$keyboard, $mouse] = $this->inputSplit($activityAt($minute), $offset);

                $rows[] = [
                    'organization_id'           => $session->organization_id,
                    'tracking_session_id'       => $session->id,
                    'keyboard_activity_percent' => $keyboard,
                    'mouse_activity_percent'    => $mouse,
                    'captured_at'               => $minute->utc()->format('Y-m-d H:i:s'),
                    'created_at'                => $now,
                    'updated_at'                => $now,
                ];
            }

            if ($rows === []) {
                continue;
            }

            foreach (array_chunk($rows, 1000) as $chunk) {
                DB::table('activities')->insert($chunk);
            }

            $this->timeEntry($user, $project, $task, $start, count($rows) * 60);
        }
    }

    /**
     * Keyboard and mouse shares for one minute, as the desktop app sends them: different from each other, with the
     * higher one equal to the minute's activity, so the DTT-227 rule (GREATEST) gives back exactly `$activity`.
     *
     * @return array{int, int} [keyboard, mouse]
     */
    private function inputSplit(int $activity, int $minute): array
    {
        $lower = max(0, $activity - self::INPUT_GAPS[$minute % count(self::INPUT_GAPS)]);

        return $minute % 2 === 0 ? [$activity, $lower] : [$lower, $activity];
    }

    private function timeEntry(User $user, Project $project, Task $task, CarbonImmutable $startedAt, int $seconds): void
    {
        TimeEntry::factory()->create([
            'user_id'          => $user->id,
            'project_id'       => $project->id,
            'task_id'          => $task->id,
            'started_at'       => $startedAt->utc(),
            'ended_at'         => $startedAt->addSeconds($seconds)->utc(),
            'captured_seconds' => $seconds,
            'tracked_seconds'  => $seconds,
        ]);
    }
}
