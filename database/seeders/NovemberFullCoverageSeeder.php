<?php

declare(strict_types = 1);

namespace Database\Seeders;

use App\Enums\TimeEntrySource;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class NovemberFullCoverageSeeder extends Seeder
{
    private const int MINIMUM_SECONDS = 8 * 3600;

    private const int DAY_START_HOUR = 9;

    private const int LUNCH_START_HOUR = 12;

    private const int LUNCH_END_HOUR = 13;

    private const int MINIMUM_CHUNK_SECONDS = 30 * 60;

    public function run(): void
    {
        $from = Carbon::parse('2026-11-01')->startOfDay();
        $to   = Carbon::today();

        Organization::query()->each(function (Organization $organization) use ($from, $to): void {
            $organization->run(fn() => $this->seedOrganization($organization, $from, $to));
        });
    }

    private function seedOrganization(Organization $organization, Carbon $from, Carbon $to): void
    {
        /** @var Collection<int, int> $memberIds */
        $memberIds = $organization->users()->pluck('users.id');
        /** @var Collection<int, Project> $projects */
        $projects = Project::query()->active()->get();

        if ($memberIds->isEmpty() || $projects->isEmpty()) {
            return;
        }

        $existing = TimeEntry::query()
            ->whereBetween('started_at', [$from->format('Y-m-d H:i:s.v'), $to->copy()->endOfDay()->format('Y-m-d H:i:s.v')])
            ->get()
            ->groupBy(fn(TimeEntry $entry): string => $entry->user_id . '|' . $entry->started_at->toDateString());

        $created = 0;

        DB::transaction(function () use ($memberIds, $projects, $existing, $from, $to, &$created): void {
            for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
                if ($day->isWeekend()) {
                    continue;
                }

                foreach ($memberIds as $memberId) {
                    /** @var Collection<int, TimeEntry> $entries */
                    $entries = $existing->get($memberId . '|' . $day->toDateString(), collect());

                    if ($entries->contains(fn(TimeEntry $entry): bool => $entry->source === TimeEntrySource::Pto)) {
                        continue;
                    }

                    $created += $this->topUpDay($day, $memberId, $entries, $projects);
                }
            }
        });

        $this->command?->info("Created {$created} tracked time entries.");
    }

    /**
     * @param Collection<int, TimeEntry> $entries
     * @param Collection<int, Project>   $projects
     */
    private function topUpDay(Carbon $day, int $memberId, Collection $entries, Collection $projects): int
    {
        $trackedSeconds = (int) $entries->sum('tracked_seconds');
        $targetSeconds  = self::MINIMUM_SECONDS + random_int(0, 18) * 300;
        $missingSeconds = $targetSeconds - $trackedSeconds;

        if ($trackedSeconds >= self::MINIMUM_SECONDS) {
            return 0;
        }

        /** @var Collection<int, array{0: int, 1: int}> $blocked */
        $blocked = $entries
            ->map(fn(TimeEntry $entry): array => [$entry->started_at->getTimestamp(), ($entry->ended_at ?? $entry->started_at)->getTimestamp()])
            ->push([$day->copy()->setTime(self::LUNCH_START_HOUR, 0)->getTimestamp(), $day->copy()->setTime(self::LUNCH_END_HOUR, 0)->getTimestamp()])
            ->sortBy(0)
            ->values();

        $cursor  = $day->copy()->setTime(self::DAY_START_HOUR, 0)->getTimestamp();
        $created = 0;

        while ($missingSeconds > 0) {
            $cursor = $this->skipBlocked($cursor, $blocked);
            $next   = $blocked->first(fn(array $interval): bool => $interval[0] > $cursor);
            $room   = $next === null ? PHP_INT_MAX : $next[0] - $cursor;

            $wanted = min($missingSeconds, random_int(90, 210) * 60);
            $length = min($wanted, $room);

            if ($length < min(self::MINIMUM_CHUNK_SECONDS, $missingSeconds)) {
                $cursor = $next[1] ?? $cursor + self::MINIMUM_CHUNK_SECONDS;

                continue;
            }

            if ($missingSeconds - $length > 0 && $missingSeconds - $length < self::MINIMUM_CHUNK_SECONDS) {
                $length = min($missingSeconds, $room);
            }

            $project = $projects->random();

            TimeEntry::factory()->forProject($project)->forUser($memberId)->create([
                'task_id'          => Task::query()->forProject($project)->inRandomOrder()->value('id'),
                'started_at'       => Carbon::createFromTimestampUTC($cursor),
                'ended_at'         => Carbon::createFromTimestampUTC($cursor + $length),
                'captured_seconds' => $length,
                'tracked_seconds'  => $length,
            ]);

            $created++;
            $missingSeconds -= $length;
            $cursor += $length;
        }

        return $created;
    }

    /**
     * @param Collection<int, array{0: int, 1: int}> $blocked
     */
    private function skipBlocked(int $cursor, Collection $blocked): int
    {
        foreach ($blocked as [$start, $end]) {
            if ($cursor >= $start && $cursor < $end) {
                $cursor = $end;
            }
        }

        return $cursor;
    }
}
