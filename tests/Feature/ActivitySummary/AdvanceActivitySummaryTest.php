<?php

declare(strict_types = 1);

use App\Jobs\SummarizeActivityWindow;
use App\Models\ActivitySlot;
use Illuminate\Support\Facades\Bus;

test('advance queues the next day of activity, and nothing for an organization without activity', function (): void {
    ['organization' => $organization, 'project' => $apollo] = reportsOrganization();
    $other                                                  = reportsOrganization()['organization'];
    trackActivity(baselineSession($organization, reportsMember($organization, 'Ada Advance'), $apollo), '2026-10-20 10:00', 10, 70);
    summarizeActivityUntil($organization, '2026-10-28 00:00:00');

    Bus::fake();

    $this->artisan('activity-summary:advance')->assertSuccessful();

    Bus::assertDispatchedTimes(SummarizeActivityWindow::class, 1);
    Bus::assertDispatched(SummarizeActivityWindow::class, fn(SummarizeActivityWindow $job) => $job->organizationId === $organization->id
        && $job->from === '2026-10-28 00:00:00'
        && $job->to === '2026-10-29 00:00:00');
    Bus::assertNotDispatched(SummarizeActivityWindow::class, fn(SummarizeActivityWindow $job) => $job->organizationId === $other->id);
});

test('a never summarized organization is summarized from its first sample, with no backfill', function (): void {
    ['organization' => $organization, 'project' => $apollo] = reportsOrganization();
    trackActivity(baselineSession($organization, reportsMember($organization, 'Ada Advance'), $apollo), '2026-10-28 10:03', 10, 70);
    tenancy()->end();

    $this->artisan('activity-summary:advance')->assertSuccessful();

    expect($organization->fresh()?->activity_summarized_until?->toDateTimeString())->toBe('2026-10-29 10:00:00')
        ->and($organization->run(fn() => (int) ActivitySlot::query()->sum('samples')))->toBe(10);
});

test('advance stops at the grace period before now', function (): void {
    ['organization' => $organization] = reportsOrganization();
    summarizeActivityUntil($organization, '2026-10-29 14:00:00');

    Bus::fake();

    $this->artisan('activity-summary:advance')->assertSuccessful();

    Bus::assertDispatched(SummarizeActivityWindow::class, fn(SummarizeActivityWindow $job) => $job->to === '2026-10-29 14:45:00');
});

test('a summary window writes the slots and only ever moves the mark forward', function (): void {
    ['organization' => $organization, 'project' => $apollo] = reportsOrganization();
    trackActivity(baselineSession($organization, reportsMember($organization, 'Ada Advance'), $apollo), '2026-10-28 10:00', 10, 70);
    summarizeActivityUntil($organization, '2026-10-28 00:00:00');

    $organization->run(fn() => SummarizeActivityWindow::dispatchSync($organization->id, '2026-10-28 00:00:00', '2026-10-29 00:00:00'));
    $organization->run(fn() => SummarizeActivityWindow::dispatchSync($organization->id, '2026-10-20 00:00:00', '2026-10-21 00:00:00'));

    expect($organization->fresh()?->activity_summarized_until?->toDateTimeString())->toBe('2026-10-29 00:00:00')
        ->and($organization->run(fn() => (int) ActivitySlot::query()->sum('samples')))->toBe(10);
});

test('advance runs the summary inside the organization it belongs to', function (): void {
    ['organization' => $organization, 'project' => $apollo] = reportsOrganization();
    trackActivity(baselineSession($organization, reportsMember($organization, 'Ada Advance'), $apollo), '2026-10-28 10:00', 10, 70);
    summarizeActivityUntil($organization, '2026-10-28 00:00:00');
    tenancy()->end();

    $this->artisan('activity-summary:advance')->assertSuccessful();

    expect($organization->fresh()?->activity_summarized_until?->toDateTimeString())->toBe('2026-10-29 00:00:00')
        ->and($organization->run(fn() => (int) ActivitySlot::query()->sum('samples')))->toBe(10);
});
