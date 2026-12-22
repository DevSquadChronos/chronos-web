<?php

declare(strict_types = 1);

use App\Enums\AlertNotificationKind;
use App\Enums\TrackingSessionStatus;
use App\Events\AlertNotification;
use App\Models\AlertNotification as AlertNotificationModel;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use Illuminate\Support\Facades\Event;

test('a crossing fires one notification with the filled body and task id', function (): void {
    [$organization, $member, , $task] = hoursFixture(7200);

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertDispatchedTimes(AlertNotification::class, 1);
    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $event): bool => $event->recipientId === $member->id
        && $event->kind === AlertNotificationKind::HoursOnTask
        && $event->taskId === $task->id
        && $event->title === 'Hourly check-in'
        && $event->body === 'You have added 2h to Design system audit. Keep the description up to date.'
        && $event->organizationSlug === $organization->slug);
});

test('a jump across multiples fires once for the latest and records the earlier ones silently', function (): void {
    [$organization, $member, $alert, $task] = hoursFixture(15000);

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertDispatchedTimes(AlertNotification::class, 1);
    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $event): bool => str_contains($event->body, 'added 4h to'));

    $keys = $organization->run(fn(): array => AlertNotificationModel::query()
        ->where('alert_id', $alert->id)
        ->where('user_id', $member->id)
        ->pluck('crossing_key')
        ->all());

    expect($keys)->toEqualCanonicalizing(["t{$task->id}:sec:7200", "t{$task->id}:sec:14400"]);
});

test('raising the repeat-every interval still notifies at the next crossing', function (): void {
    [$organization, $member, $alert, $task] = hoursFixture(28800, everyHours: 1);

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertDispatchedTimes(AlertNotification::class, 1);

    $organization->run(function () use ($alert, $task, $member): void {
        $alert->update(['every_hours' => 2]);

        TimeEntry::factory()->create([
            'project_id'       => $task->project_id,
            'task_id'          => $task->id,
            'user_id'          => $member->id,
            'tracked_seconds'  => 7200,
            'captured_seconds' => 7200,
        ]);
    });

    runEvaluate($organization);

    Event::assertDispatchedTimes(AlertNotification::class, 2);
    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $event): bool => str_contains($event->body, 'added 10h to'));
});

test('a second sweep with no new time stays silent', function (): void {
    [$organization] = hoursFixture(7200);

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);
    runEvaluate($organization);

    Event::assertDispatchedTimes(AlertNotification::class, 1);
});

test('an alert with a zero interval never fires', function (): void {
    [$organization] = hoursFixture(7200, everyHours: 0);

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertNotDispatched(AlertNotification::class);
});

test('a paused alert never fires', function (): void {
    [$organization] = hoursFixture(7200, active: false);

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertNotDispatched(AlertNotification::class);
});

test('in-progress tracking crosses live from unsynced time without a closed period', function (): void {
    [$organization, $member, , $task] = hoursFixture(0);

    $organization->run(fn(): TrackingSession => TrackingSession::factory()->create([
        'user_id'             => $member->id,
        'task_id'             => $task->id,
        'status'              => TrackingSessionStatus::Running,
        'unsynced_elapsed_ms' => 7200 * 1000,
    ]));

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertDispatchedTimes(AlertNotification::class, 1);
    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $event): bool => $event->recipientId === $member->id
        && $event->kind === AlertNotificationKind::HoursOnTask
        && $event->taskId === $task->id
        && $event->body === 'You have added 2h to Design system audit. Keep the description up to date.');
});

test('live tracking time adds on top of persisted time to reach the next crossing', function (): void {
    [$organization, $member, , $task] = hoursFixture(6600);

    $organization->run(fn(): TrackingSession => TrackingSession::factory()->create([
        'user_id'             => $member->id,
        'task_id'             => $task->id,
        'status'              => TrackingSessionStatus::Running,
        'unsynced_elapsed_ms' => 1200 * 1000,
    ]));

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertDispatchedTimes(AlertNotification::class, 1);
    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $event): bool => str_contains($event->body, 'added 2h to'));
});

test('a paused session does not contribute its in-progress time', function (): void {
    [$organization, $member, , $task] = hoursFixture(0);

    $organization->run(fn(): TrackingSession => TrackingSession::factory()->paused()->create([
        'user_id'             => $member->id,
        'task_id'             => $task->id,
        'unsynced_elapsed_ms' => 7200 * 1000,
    ]));

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertNotDispatched(AlertNotification::class);
});
