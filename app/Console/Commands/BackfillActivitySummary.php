<?php

declare(strict_types = 1);

namespace App\Console\Commands;

use App\Actions\ActivitySummary\BuildActivitySlotRows;
use App\Actions\ActivitySummary\QueueNextSummaryWindow;
use App\Enums\QueueConnection;
use App\Jobs\SummarizeActivityWindow;
use App\Models\Activity;
use App\Models\ActivitySlot;
use App\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Bus;

#[Signature('activity-summary:backfill {--organization=* : Organization ids; every organization when omitted} {--verify : Compare a sample of stored slots with a rebuild, writing nothing}')]
#[Description('Build the activity summary of existing organizations from their history')]
class BackfillActivitySummary extends Command
{
    private const int VERIFY_SAMPLE = 20;

    public function handle(BuildActivitySlotRows $buildActivitySlotRows): int
    {
        $ids     = array_map(intval(...), (array) $this->option('organization'));
        $verify  = (bool) $this->option('verify');
        $until   = ActivitySlot::slotStart(CarbonImmutable::now()->subMinutes(QueueNextSummaryWindow::GRACE_MINUTES));
        $results = 0;

        Organization::query()
            ->when($ids !== [], fn(Builder $query): Builder => $query->whereKey($ids))
            ->each(function (Organization $organization) use ($verify, $until, $buildActivitySlotRows, &$results): void {
                $results += $organization->run(fn(): int => $verify
                    ? $this->verify($organization, $buildActivitySlotRows)
                    : $this->backfill($organization, $until));
            });

        return $verify && $results > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function backfill(Organization $organization, CarbonImmutable $until): int
    {
        $first = Activity::query()->min('captured_at');

        if (is_null($first)) {
            $this->line("Organization $organization->id: no activity to summarize.");

            return 0;
        }

        $jobs = [];

        for ($month = CarbonImmutable::parse((string) $first, 'UTC')->startOfMonth(); $month->lessThan($until); $month = $month->addMonth()) {
            $jobs[] = new SummarizeActivityWindow(
                $organization->id,
                $month->toDateTimeString(),
                $month->addMonth()->min($until)->toDateTimeString(),
                backfill: true,
            );
        }

        Bus::chain($jobs)->onConnection(QueueConnection::LongTimeout->value)->dispatch();

        $queued = count($jobs);

        $this->line("Organization $organization->id: queued $queued monthly summary job(s).");

        return $queued;
    }

    private function verify(Organization $organization, BuildActivitySlotRows $buildActivitySlotRows): int
    {
        $differences = 0;

        $days = ActivitySlot::query()
            ->selectRaw('user_id, DATE(slot_start) as day')
            ->where('slot_start', '<', $organization->activity_summarized_until ?? CarbonImmutable::now())
            ->distinct()
            ->inRandomOrder()
            ->limit(self::VERIFY_SAMPLE)
            ->toBase()
            ->get();

        foreach ($days as $day) {
            $from = CarbonImmutable::parse((string) $day->day, 'UTC');
            $to   = $from->addDay()->min($organization->activity_summarized_until ?? $from->addDay());

            $stored = ActivitySlot::query()
                ->where('user_id', (int) $day->user_id)
                ->where('slot_start', '>=', $from->toDateTimeString())
                ->where('slot_start', '<', $to->toDateTimeString())
                ->toBase()
                ->select(['slot_start', 'project_id', 'covered', 'covering_projects', 'in_timer_period', 'samples', 'activity_sum', 'idle_units', 'zero_samples', 'meeting_samples'])
                ->get();

            $rebuilt = $buildActivitySlotRows->handle([(int) $day->user_id], $from, $to)->get();

            if ($this->normalize($stored) !== $this->normalize($rebuilt)) {
                $differences++;
                $this->warn("Organization $organization->id: person $day->user_id differs on $day->day.");
            }
        }

        $this->line("Organization $organization->id: $differences of {$days->count()} sampled person-days differ.");

        return $differences;
    }

    /**
     * @param iterable<object> $rows
     * @return list<string>
     */
    private function normalize(iterable $rows): array
    {
        $normalized = [];

        foreach ($rows as $row) {
            $values = (array) $row;

            $counters = array_map(
                fn(string $column): int => (int) $values[$column],
                ['project_id', 'covered', 'in_timer_period', 'samples', 'activity_sum', 'idle_units', 'zero_samples', 'meeting_samples'],
            );

            $normalized[] = CarbonImmutable::parse((string) $values['slot_start'])->toDateTimeString() . '|' . $values['covering_projects'] . '|' . implode('|', $counters);
        }

        sort($normalized);

        return $normalized;
    }
}
