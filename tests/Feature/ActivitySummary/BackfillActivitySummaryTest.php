<?php

declare(strict_types = 1);

use App\Jobs\SummarizeActivityWindow;
use App\Models\ActivitySlot;
use Illuminate\Support\Facades\Bus;

test('backfill chains one summary job per month, oldest first, up to the grace period', function (): void {
    ['organization' => $organization, 'project' => $apollo] = reportsOrganization();
    $session                                                = baselineSession($organization, reportsMember($organization, 'Bea Backfill'), $apollo);
    trackActivity($session, '2026-08-15 10:00', 10, 70);
    trackActivity($session, '2026-10-20 10:00', 10, 70);

    Bus::fake();

    $this->artisan('activity-summary:backfill', ['--organization' => [$organization->id]])->assertSuccessful();

    Bus::assertChained([
        fn(SummarizeActivityWindow $job) => $job->from === '2026-08-01 00:00:00' && $job->to === '2026-09-01 00:00:00',
        fn(SummarizeActivityWindow $job) => $job->from === '2026-09-01 00:00:00' && $job->to === '2026-10-01 00:00:00',
        fn(SummarizeActivityWindow $job) => $job->from === '2026-10-01 00:00:00' && $job->to === '2026-10-29 14:45:00',
    ]);
});

test('verify finds no difference on an untouched summary and reports a corrupted slot', function (): void {
    ['organization' => $organization, 'project' => $apollo] = reportsOrganization();
    trackActivity(baselineSession($organization, reportsMember($organization, 'Bea Backfill'), $apollo), '2026-10-20 10:00', 30, 70);
    summarizeActivityUntil($organization, '2026-10-29 00:00:00');

    $this->artisan('activity-summary:backfill', ['--organization' => [$organization->id], '--verify' => true])->assertSuccessful();

    $organization->run(fn() => ActivitySlot::query()->limit(1)->update(['activity_sum' => 1]));

    $this->artisan('activity-summary:backfill', ['--organization' => [$organization->id], '--verify' => true])->assertFailed();
});

test('backfill queues nothing for an organization without activity', function (): void {
    ['organization' => $organization] = reportsOrganization();
    Bus::fake();

    $this->artisan('activity-summary:backfill', ['--organization' => [$organization->id]])
        ->expectsOutput("Organization {$organization->id}: no activity to summarize.")
        ->assertSuccessful();

    Bus::assertNothingDispatched();
});
