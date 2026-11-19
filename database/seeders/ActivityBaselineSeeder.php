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
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ActivityBaselineSeeder extends Seeder
{
    private const string OWNER_EMAIL = 'dev@devsquad.com';

    private const int HISTORY_WEEKS = 8;

    private const array INPUT_GAPS = [12, 30, 5, 21, 40, 17];

    private const array WEEK_SCHEDULE = [['09:00', 180], ['13:00', 240]];

    private const array HISTORY_SCHEDULE = [['09:00', 120], ['13:00', 60]];

    private const int INSERT_CHUNK = 2000;

    /** @var list<array<string, mixed>> */
    private array $activityRows = [];

    /** @var list<array{int, int}> start timestamp and seconds of each work block to save as a time entry */
    private array $blocks = [];

    /** @var array<string, array{name: string, timezone: ?string, usual: int, week: ?int, historyDays: int, changes: list<array{int, string, int, int}>}> */
    private const array PEOPLE = [
        'mia'     => ['name' => 'Mia Lee', 'timezone' => 'America/Sao_Paulo', 'usual' => 70, 'week' => 70, 'historyDays' => 12, 'changes' => [[1, '09:00', 60, 30], [1, '13:10', 100, 35], [2, '11:40', 10, 20]]],
        'gabriel' => ['name' => 'Gabriel Lima', 'timezone' => null, 'usual' => 70, 'week' => 60, 'historyDays' => 12, 'changes' => []],
        'carla'   => ['name' => 'Carla Dias', 'timezone' => null, 'usual' => 70, 'week' => 62, 'historyDays' => 12, 'changes' => []],
        'bruno'   => ['name' => 'Bruno Costa', 'timezone' => null, 'usual' => 70, 'week' => 71, 'historyDays' => 12, 'changes' => []],
        'diego'   => ['name' => 'Diego Alves', 'timezone' => null, 'usual' => 60, 'week' => 66, 'historyDays' => 12, 'changes' => [[2, '10:00', 60, 90]]],
        'eva'     => ['name' => 'Eva Rocha', 'timezone' => null, 'usual' => 70, 'week' => 50, 'historyDays' => 5, 'changes' => []],
        'helena'  => ['name' => 'Helena Martins', 'timezone' => null, 'usual' => 70, 'week' => null, 'historyDays' => 12, 'changes' => []],
    ];

    public function run(): void
    {
        $owner        = User::query()->where('email', self::OWNER_EMAIL)->first();
        $organization = $owner?->currentOrganization;

        if (!$organization instanceof Organization) {
            return;
        }

        $organization->run(fn() => DB::transaction(function () use ($organization): void {
            $project = Project::query()->active()->orderBy('id')->first() ?? Project::factory()->create(['name' => 'Activity baseline demo']);
            $task    = Task::query()->where('project_id', $project->id)->where('title', 'Activity baseline demo')->first()
                ?? Task::factory()->create(['project_id' => $project->id, 'title' => 'Activity baseline demo']);

            foreach (self::PEOPLE as $key => $person) {
                $this->seedPerson($organization, $project, $task, $key, $person);
            }
        }));

        // Bulk inserts skip the model observers, so rebuild the activity summary from the seeded history.
        Artisan::call('activity-summary:backfill', ['--organization' => [$organization->id]]);
    }

    /** @param array{name: string, timezone: ?string, usual: int, week: ?int, historyDays: int, changes: list<array{int, string, int, int}>} $person */
    private function seedPerson(Organization $organization, Project $project, Task $task, string $key, array $person): void
    {
        $user = $this->member($organization, $project, $key, $person);
        $this->forget($user);

        $this->activityRows = [];
        $this->blocks       = [];

        $timezone = $user->resolvedTimezone();
        $monday   = CarbonImmutable::now($timezone)->startOfWeek();
        $session  = TrackingSession::factory()->startedBy($user)->create(['task_id' => $task->id, 'started_at' => $monday->subWeeks(self::HISTORY_WEEKS)]);

        foreach ($this->historyDays($monday, $person['historyDays']) as $day) {
            $this->work($session, $day, self::HISTORY_SCHEDULE, fn(): int => $person['usual']);
        }

        for ($day = $monday; $day->lessThanOrEqualTo(CarbonImmutable::now($timezone)) && !$day->isWeekend(); $day = $day->addDay()) {
            if ($person['week'] === null) {
                $this->timeEntry($user, $project, $task, $day->setTimeFromTimeString('10:00'), 7200);

                continue;
            }

            $windows = $this->changeWindows($person['changes'], (int) $monday->diffInDays($day), $day);
            $this->work($session, $day, self::WEEK_SCHEDULE, fn(int $timestamp): int => $this->activityAt($windows, $timestamp, (int) $person['week']));
        }

        $this->save($user, $session, $project, $task);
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

    /**
     * @param list<array{int, string, int, int}> $changes
     * @return list<array{int, int, int}> start timestamp, end timestamp and activity of each change on that weekday
     */
    private function changeWindows(array $changes, int $weekday, CarbonImmutable $day): array
    {
        $windows = [];

        foreach ($changes as [$changeDay, $from, $minutes, $activity]) {
            if ($changeDay !== $weekday) {
                continue;
            }

            $start     = $day->setTimeFromTimeString($from);
            $windows[] = [$start->getTimestamp(), $start->addMinutes($minutes)->getTimestamp(), $activity];
        }

        return $windows;
    }

    /** @param list<array{int, int, int}> $windows */
    private function activityAt(array $windows, int $timestamp, int $usual): int
    {
        foreach ($windows as [$start, $end, $activity]) {
            if ($timestamp >= $start && $timestamp < $end) {
                return $activity;
            }
        }

        return $usual;
    }

    /**
     * Collects the activity rows and time entry blocks of one day; `save()` writes them.
     *
     * @param list<array{string, int}> $schedule
     * @param callable(int): int $activityAt receives the minute's timestamp
     */
    private function work(TrackingSession $session, CarbonImmutable $day, array $schedule, callable $activityAt): void
    {
        $now       = CarbonImmutable::now();
        $nowStamp  = $now->getTimestamp();
        $nowString = $now->format('Y-m-d H:i:s');

        foreach ($schedule as [$from, $minutes]) {
            $startStamp = $day->setTimeFromTimeString($from)->getTimestamp();
            $count      = 0;

            for ($offset = 0; $offset < $minutes; $offset++) {
                $timestamp = $startStamp + $offset * 60;

                if ($timestamp > $nowStamp) {
                    break;
                }

                [$keyboard, $mouse] = $this->inputSplit($activityAt($timestamp), $offset);

                $this->activityRows[] = [
                    'organization_id'           => $session->organization_id,
                    'tracking_session_id'       => $session->id,
                    'keyboard_activity_percent' => $keyboard,
                    'mouse_activity_percent'    => $mouse,
                    'captured_at'               => gmdate('Y-m-d H:i:s', $timestamp),
                    'created_at'                => $nowString,
                    'updated_at'                => $nowString,
                ];

                $count++;
            }

            if ($count > 0) {
                $this->blocks[] = [$startStamp, $count * 60];
            }
        }
    }

    /** Writes the collected activity, time entries and tracking session periods in a few large inserts. */
    private function save(User $user, TrackingSession $session, Project $project, Task $task): void
    {
        foreach (array_chunk($this->activityRows, self::INSERT_CHUNK) as $chunk) {
            DB::table('activities')->insert($chunk);
        }

        $now     = CarbonImmutable::now()->format('Y-m-d H:i:s');
        $entries = array_map(fn(array $block): array => [
            'organization_id'  => $session->organization_id,
            'project_id'       => $project->id,
            'task_id'          => $task->id,
            'user_id'          => $user->id,
            'started_at'       => gmdate('Y-m-d H:i:s', $block[0]),
            'ended_at'         => gmdate('Y-m-d H:i:s', $block[0] + $block[1]),
            'captured_seconds' => $block[1],
            'tracked_seconds'  => $block[1],
            'created_at'       => $now,
            'updated_at'       => $now,
        ], $this->blocks);

        foreach (array_chunk($entries, self::INSERT_CHUNK) as $chunk) {
            DB::table('time_entries')->insert($chunk);
        }

        $entryIds = DB::table('time_entries')->where('user_id', $user->id)->pluck('id', 'started_at')
            ->mapWithKeys(fn(int $id, string $startedAt): array => [substr($startedAt, 0, 19) => $id]);

        $periods = array_map(fn(array $entry): array => [
            'tracking_session_id' => $session->id,
            'time_entry_id'       => $entryIds[$entry['started_at']],
            'started_at'          => $entry['started_at'] . '.000',
            'ended_at'            => $entry['ended_at'] . '.000',
            'created_at'          => $now . '.000',
            'updated_at'          => $now . '.000',
        ], $entries);

        foreach (array_chunk($periods, self::INSERT_CHUNK) as $chunk) {
            DB::table('tracking_session_periods')->insert($chunk);
        }
    }

    /** @return array{int, int} [keyboard, mouse] */
    private function inputSplit(int $activity, int $minute): array
    {
        $lower = max(0, $activity - self::INPUT_GAPS[$minute % count(self::INPUT_GAPS)]);

        return $minute % 2 === 0 ? [$activity, $lower] : [$lower, $activity];
    }

    private function timeEntry(User $user, Project $project, Task $task, CarbonImmutable $startedAt, int $seconds): TimeEntry
    {
        return TimeEntry::factory()->create([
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
