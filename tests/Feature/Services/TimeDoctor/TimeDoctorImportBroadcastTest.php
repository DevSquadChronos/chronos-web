<?php

declare(strict_types = 1);

use App\Enums\QueuePriority;
use App\Events\TimeDoctorImportProgressed;
use App\Services\TimeDoctor\Actions\Import\BroadcastTimeDoctorImportProgress;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
});

/** @return array<string, mixed> */
function importProgressFakes(): array
{
    return [
        'td.test/api/1.0/login'     => Http::response(['data' => ['token' => 'login-token', 'expiresAt' => now()->addDay()->toIso8601String()]]),
        'td.test/api/1.0/users*'    => Http::response(['data' => []]),
        'td.test/api/1.0/projects*' => Http::response(['data' => []]),
        'td.test/api/1.0/tasks*'    => Http::response(['data' => []]),
    ];
}

test('the progress event goes to the organization private channel with only the live numbers', function (): void {
    $progress = [
        'state'         => 'running',
        'phase'         => 'project',
        'progress'      => 40,
        'processedJobs' => 2,
        'totalJobs'     => 5,
        'failedJobs'    => 0,
        'summary'       => [],
    ];

    $event = new TimeDoctorImportProgressed(7, $progress);

    expect($event)->toBeInstanceOf(ShouldBroadcast::class)
        ->and($event->broadcastOn())->toEqual([new PrivateChannel('organizations.7.time-doctor.progress')])
        ->and($event->broadcastAs())->toBe('time-doctor.import.progressed')
        ->and($event->broadcastQueue())->toBe(QueuePriority::UrgentNotification->value)
        ->and($event->broadcastWith())->toBe($progress);
});

test('a running import announces each phase and its end to the organization', function (): void {
    [$organization, $owner] = $this->connectedTimeDoctorOrganization();
    Http::fake(importProgressFakes());
    Event::fake([TimeDoctorImportProgressed::class]);

    $this->runTimeDoctorImport($organization, $owner);

    $phases = collect(Event::dispatched(TimeDoctorImportProgressed::class))
        ->map(fn(array $dispatched): TimeDoctorImportProgressed => $dispatched[0])
        ->filter(fn(TimeDoctorImportProgressed $event): bool => $event->organizationId === $organization->id);

    expect($phases->pluck('progress.phase')->filter()->unique()->values()->all())->toContain('user', 'project', 'task', 'time_entry')
        ->and($phases->last()->progress)->toMatchArray(['state' => 'finished', 'progress' => 100, 'failedJobs' => 0])
        ->and($phases->last()->progress)->not->toHaveKeys(['skipped', 'failed', 'notes']);
});

test('a failed step still ends with a finished with failures announcement', function (): void {
    [$organization, $owner] = $this->connectedTimeDoctorOrganization();
    Http::fake([...importProgressFakes(), 'td.test/api/1.0/users*' => Http::response([], 500)]);
    Event::fake([TimeDoctorImportProgressed::class]);

    $this->runTimeDoctorImport($organization, $owner);

    $last = collect(Event::dispatched(TimeDoctorImportProgressed::class))->last()[0];

    expect($last->progress)->toMatchArray(['state' => 'finished_with_failures', 'failedJobs' => 1]);
});

test('progress updates are spaced out but a forced one always goes out', function (): void {
    [$organization, $owner, $connection] = $this->connectedTimeDoctorOrganization();
    $connection->update(['import_batch_id' => 'batch-1']);
    Cache::flush();
    Event::fake([TimeDoctorImportProgressed::class]);

    $broadcast = new BroadcastTimeDoctorImportProgress($organization->id);

    $broadcast->handle('batch-1');
    $broadcast->handle('batch-1');
    Event::assertDispatchedTimes(TimeDoctorImportProgressed::class, 1);

    $broadcast->handle('batch-1', force: true);
    Event::assertDispatchedTimes(TimeDoctorImportProgressed::class, 2);
});

test('an update for a batch that is no longer the current import is not announced', function (): void {
    [$organization, $owner, $connection] = $this->connectedTimeDoctorOrganization();
    $connection->update(['import_batch_id' => 'current-batch']);
    Event::fake([TimeDoctorImportProgressed::class]);

    new BroadcastTimeDoctorImportProgress($organization->id)->handle('old-batch', force: true);

    Event::assertNotDispatched(TimeDoctorImportProgressed::class);
});
