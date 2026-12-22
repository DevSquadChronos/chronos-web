<?php

declare(strict_types = 1);

use App\Actions\ActivitySummary\BuildActivitySlotRows;
use App\Actions\ActivitySummary\QueueActivitySummaryRefresh;
use App\Actions\ActivitySummary\SummarizeActivitySlots;
use App\Jobs\RefreshActivitySummary;
use App\Models\Activity;
use App\Models\ActivitySlot;
use App\Models\ActivitySummaryRefresh;
use App\Models\Organization;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\TrackingSessionPeriod;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;

/** @return array{organization: Organization, person: User, session: TrackingSession} */
function summarizedPerson(): array
{
    ['organization' => $organization, 'project' => $apollo] = reportsOrganization();
    $person                                                 = reportsMember($organization, 'Rey Refresh');
    $session                                                = baselineSession($organization, $person, $apollo);

    trackActivity($session, '2026-10-20 10:00', 10, 70);
    summarizeActivityUntil($organization, '2026-10-29 00:00:00');
    tenancy()->end();

    return ['organization' => $organization->fresh() ?? $organization, 'person' => $person, 'session' => $session];
}

/** @return list<array{string, string}> */
function pendingRefreshes(Organization $organization): array
{
    return $organization->run(fn() => ActivitySummaryRefresh::query()->orderBy('id')->get()
        ->map(fn(ActivitySummaryRefresh $refresh) => [$refresh->starts_at->toDateTimeString(), $refresh->ends_at->toDateTimeString()])
        ->all());
}

test('a late sample queues one delayed refresh, even past the watermark a window in progress is about to move, and live time queues nothing', function (): void {
    ['organization' => $organization, 'session' => $session] = summarizedPerson();
    Queue::fake();

    $organization->run(function () use ($session): void {
        Activity::factory()->forSession($session)->create(['captured_at' => '2026-10-20 12:00:00']);
        Activity::factory()->forSession($session)->create(['captured_at' => '2026-10-20 12:01:00']);
        Activity::factory()->forSession($session)->create(['captured_at' => '2026-10-29 10:00:00']);
        Activity::factory()->forSession($session)->create(['captured_at' => '2026-10-29 14:50:00']);
    });

    expect(pendingRefreshes($organization))->toBe([
        ['2026-10-20 12:00:00', '2026-10-20 12:01:00'],
        ['2026-10-20 12:01:00', '2026-10-20 12:02:00'],
        ['2026-10-29 10:00:00', '2026-10-29 10:01:00'],
    ]);
    Queue::assertPushed(RefreshActivitySummary::class, 1);
    Queue::assertPushed(RefreshActivitySummary::class, fn(RefreshActivitySummary $job) => $job->delay === QueueActivitySummaryRefresh::DELAY_SECONDS);
});

test('an organization whose first window is still running queues the refresh too', function (): void {
    ['organization' => $organization, 'project' => $apollo] = reportsOrganization();
    $session                                                = baselineSession($organization, reportsMember($organization, 'Rey Refresh'), $apollo);
    Queue::fake();

    $organization->run(fn() => Activity::factory()->forSession($session)->create(['captured_at' => '2026-10-20 12:00:00']));

    expect(pendingRefreshes($organization))->toBe([['2026-10-20 12:00:00', '2026-10-20 12:01:00']]);
    Queue::assertPushed(RefreshActivitySummary::class, 1);
});

test('a refresh that cannot get the organization lock is released for later and keeps its pending time', function (): void {
    ['organization' => $organization, 'person' => $person] = summarizedPerson();
    $organization->run(fn() => ActivitySummaryRefresh::query()->create(['user_id' => $person->id, 'starts_at' => '2026-10-20 10:00:00', 'ends_at' => '2026-10-20 10:05:00']));
    Cache::lock("activity-summary:{$organization->id}", SummarizeActivitySlots::LOCK_SECONDS)->get();
    Sleep::fake(syncWithCarbon: true);

    $job = new RefreshActivitySummary($organization->id, $person->id)->withFakeQueueInteractions();
    $organization->run(fn() => app()->call([$job, 'handle']));

    $job->assertReleased(30);
    expect(pendingRefreshes($organization))->toBe([['2026-10-20 10:00:00', '2026-10-20 10:05:00']]);
});

test('creating, moving, deleting and restoring a past entry queue the time it covered and now covers', function (): void {
    ['organization' => $organization, 'person' => $person] = summarizedPerson();
    Queue::fake();

    $organization->run(function () use ($person): void {
        $entry = TimeEntry::factory()->create(['user_id' => $person->id, 'started_at' => '2026-10-21 09:00:00', 'ended_at' => '2026-10-21 10:00:00']);
        $entry->update(['started_at' => '2026-10-22 09:00:00', 'ended_at' => '2026-10-22 10:00:00']);
        $entry->update(['tracked_seconds' => 120]);
        $entry->delete();
        $entry->restore();
    });

    expect(pendingRefreshes($organization))->toBe([
        ['2026-10-21 09:00:00', '2026-10-21 10:00:00'],
        ['2026-10-21 09:00:00', '2026-10-21 10:00:00'],
        ['2026-10-22 09:00:00', '2026-10-22 10:00:00'],
        ['2026-10-22 09:00:00', '2026-10-22 10:00:00'],
        ['2026-10-22 09:00:00', '2026-10-22 10:00:00'],
    ]);
});

test('changing a timer period queues its refresh, and a timezone change queues nothing', function (): void {
    ['organization' => $organization, 'person' => $person, 'session' => $session] = summarizedPerson();
    Queue::fake();

    $organization->run(fn() => TrackingSessionPeriod::query()->where('tracking_session_id', $session->id)->firstOrFail()->update(['ended_at' => '2026-10-20 10:05:00']));
    $person->update(['timezone' => 'Asia/Kolkata']);

    expect(pendingRefreshes($organization))->toBe([
        ['2026-10-20 10:00:00', '2026-10-20 10:10:00'],
        ['2026-10-20 10:00:00', '2026-10-20 10:05:00'],
    ]);
});

test('the refresh rebuilds the changed time exactly and clears what it handled', function (): void {
    ['organization' => $organization, 'person' => $person, 'session' => $session] = summarizedPerson();

    // The sync queue runs the refresh as soon as each late sample is stored.
    $organization->run(function () use ($session): void {
        Activity::factory()->forSession($session)->count(3)->sequence(fn($sequence) => ['captured_at' => CarbonImmutable::parse('2026-10-20 10:10:00')->addMinutes($sequence->index)])->create();
    });

    $stored  = $organization->run(fn() => ActivitySlot::query()->where('user_id', $person->id)->orderBy('slot_start')->orderBy('covered')->get(['slot_start', 'covered', 'samples', 'activity_sum'])->map(fn(ActivitySlot $slot) => [$slot->slot_start->toDateTimeString(), $slot->covered, $slot->samples, $slot->activity_sum])->all());
    $rebuilt = $organization->run(fn() => app(BuildActivitySlotRows::class)->handle([$person->id], CarbonImmutable::parse('2026-10-19'), CarbonImmutable::parse('2026-10-29'))->orderBy('slot_start')->orderBy('covered')->get()->map(fn(object $row) => [CarbonImmutable::parse($row->slot_start)->toDateTimeString(), (bool) $row->covered, (int) $row->samples, (int) $row->activity_sum])->all());

    expect($stored)->toBe($rebuilt)
        ->and(array_sum(array_column($stored, 2)))->toBe(13)
        ->and(pendingRefreshes($organization))->toBeEmpty();
});

test('a failure to queue the refresh never fails the write that triggered it', function (): void {
    ['organization' => $organization, 'session' => $session] = summarizedPerson();
    Log::spy();
    $this->mock(QueueActivitySummaryRefresh::class)->shouldReceive('handle')->andThrow(new RuntimeException('queue down'));

    $organization->run(fn() => Activity::factory()->forSession($session)->create(['captured_at' => '2026-10-20 12:00:00']));

    expect($organization->run(fn() => Activity::query()->where('captured_at', '2026-10-20 12:00:00')->exists()))->toBeTrue();
    Log::shouldHaveReceived('error')->once();
});

test('deleting a task drops its samples from the summary', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo] = reportsOrganization();
    $person                                                                    = reportsMember($organization, 'Tia Task');
    $kept                                                                      = baselineSession($organization, $person, $apollo);
    $dropped                                                                   = baselineSession($organization, $person, $apollo);

    trackActivity($kept, '2026-10-20 09:00', 60, 80);
    trackActivity($dropped, '2026-10-20 11:00', 60, 20);
    summarizeActivityUntil($organization, '2026-10-29 14:45:00');

    $organization->run(fn() => Task::query()->findOrFail($dropped->task_id)->delete());

    $row = reportsOverviewPeople(reportsOverview($owner, ['period' => 'last-week']))['Tia Task'];

    expect($row['activityPercent'])->toBe(80)
        ->and($row['idleSeconds'])->toBe(720)
        ->and(pendingRefreshes($organization))->toBeEmpty();
});

test('overlapping pending ranges are rebuilt once, as a single range, and all cleared', function (): void {
    ['organization' => $organization, 'person' => $person] = summarizedPerson();
    $organization->run(function () use ($person): void {
        ActivitySlot::query()->delete();
        ActivitySummaryRefresh::query()->create(['user_id' => $person->id, 'starts_at' => '2026-10-20 10:00:00', 'ends_at' => '2026-10-20 10:06:00']);
        ActivitySummaryRefresh::query()->create(['user_id' => $person->id, 'starts_at' => '2026-10-20 10:03:00', 'ends_at' => '2026-10-20 10:10:00']);
    });

    $summarizeActivitySlots = Mockery::mock(SummarizeActivitySlots::class, [app(BuildActivitySlotRows::class)])->makePartial();
    $summarizeActivitySlots->shouldReceive('handle')
        ->once()
        ->withArgs(fn(Organization $organization, array $userIds, CarbonImmutable $from, CarbonImmutable $to): bool => $from->toDateTimeString() === '2026-10-20 10:00:00'
            && $to->toDateTimeString() === '2026-10-20 10:10:00')
        ->passthru();
    $this->instance(SummarizeActivitySlots::class, $summarizeActivitySlots);

    $organization->run(fn() => app()->call([new RefreshActivitySummary($organization->id, $person->id), 'handle']));

    expect(pendingRefreshes($organization))->toBeEmpty()
        ->and($organization->run(fn() => (int) ActivitySlot::query()->sum('samples')))->toBe(10);
});

test('a task is still deleted when its activity summary refresh cannot be queued', function (): void {
    ['organization' => $organization, 'session' => $session] = summarizedPerson();
    Log::spy();
    $this->mock(QueueActivitySummaryRefresh::class)->shouldReceive('handle')->andThrow(new RuntimeException('queue down'));

    $organization->run(fn() => Task::query()->findOrFail($session->task_id)->delete());

    expect($organization->run(fn() => Task::query()->find($session->task_id)))->toBeNull();
    Log::shouldHaveReceived('error')->withArgs(fn(string $message, array $context) => $message === 'Could not queue the activity summary refresh for a deleted task'
        && $context['task_id'] === $session->task_id)->once();
});

test('a refresh with nothing pending leaves the summary alone', function (): void {
    ['organization' => $organization, 'person' => $person] = summarizedPerson();
    $organization->run(fn() => ActivitySlot::query()->update(['activity_sum' => 1]));

    $organization->run(fn() => app()->call([new RefreshActivitySummary($organization->id, $person->id), 'handle']));

    expect($organization->run(fn() => ActivitySlot::query()->distinct()->pluck('activity_sum')->map(intval(...))->all()))->toBe([1]);
});

test('a task or a timer period removed outside an organization queues no refresh', function (): void {
    ['organization' => $organization, 'session' => $session] = summarizedPerson();
    $task                                                    = $organization->run(fn() => Task::query()->findOrFail($session->task_id));
    $period                                                  = $organization->run(fn() => TrackingSessionPeriod::factory()->create(['tracking_session_id' => $session->id, 'started_at' => '2026-10-20 10:00:00', 'ended_at' => '2026-10-20 10:10:00']));
    $organization->run(fn() => ActivitySummaryRefresh::query()->delete());
    Queue::fake();

    $period->delete();
    $task->delete();

    expect(pendingRefreshes($organization))->toBeEmpty();
    Queue::assertNothingPushed();
});
