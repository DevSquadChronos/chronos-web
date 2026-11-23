<?php

declare(strict_types = 1);

use App\Enums\AlertNotificationKind;
use App\Events\AlertNotification;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;

test('broadcasts a task-kind notification on the recipient private channel with taskId', function (): void {
    $event = new AlertNotification(
        recipientId: 42,
        id: 'alert-1-u42-t5:mult:2',
        kind: AlertNotificationKind::HoursOnTask,
        title: 'Hourly check-in',
        body: 'You have added 4h to Design system audit.',
        organizationSlug: 'devsquad-rmfl',
        taskId: 5,
    );

    $channels = $event->broadcastOn();

    expect($event)->toBeInstanceOf(ShouldBroadcast::class)
        ->and($event->broadcastQueue())->toBe('urgent-notification')
        ->and($event->broadcastAs())->toBe('alert.notification')
        ->and($channels)->toHaveCount(1)
        ->and($channels[0])->toBeInstanceOf(PrivateChannel::class)
        ->and($channels[0]->name)->toBe('private-users.42')
        ->and($event->broadcastWith())->toBe([
            'id'               => 'alert-1-u42-t5:mult:2',
            'kind'             => 'hours_on_task',
            'title'            => 'Hourly check-in',
            'body'             => 'You have added 4h to Design system audit.',
            'organizationSlug' => 'devsquad-rmfl',
            'taskId'           => 5,
        ]);
});

test('omits the taskId key for idle notifications', function (): void {
    $event = new AlertNotification(
        recipientId: 7,
        id: 'alert-9-u7-day:2026-10-26',
        kind: AlertNotificationKind::IdleTime,
        title: 'Idle check',
        body: 'Your idle time today is 22%.',
        organizationSlug: 'acme',
        taskId: null,
    );

    expect($event->broadcastWith())->toBe([
        'id'               => 'alert-9-u7-day:2026-10-26',
        'kind'             => 'idle_time',
        'title'            => 'Idle check',
        'body'             => 'Your idle time today is 22%.',
        'organizationSlug' => 'acme',
    ])->and($event->broadcastWith())->not->toHaveKey('taskId');
});

test('never leaks a taskId for idle even if one is passed', function (): void {
    $event = new AlertNotification(
        recipientId: 7,
        id: 'alert-9-u7-day:2026-10-26',
        kind: AlertNotificationKind::IdleTime,
        title: 'Idle check',
        body: 'Body',
        organizationSlug: 'acme',
        taskId: 99,
    );

    expect($event->broadcastWith())->not->toHaveKey('taskId');
});

test('a suspicious command notification has no taskId even if one is passed', function (): void {
    $event = new AlertNotification(
        recipientId: 7,
        id: 'suspicious-activity-event:15',
        kind: AlertNotificationKind::SuspiciousCommand,
        title: 'Suspicious command detected',
        body: 'Jane Doe ran a suspicious command: Reverse shell or raw listener.',
        organizationSlug: 'acme',
        taskId: 99,
    );

    expect($event->broadcastWith())->toBe([
        'id'               => 'suspicious-activity-event:15',
        'kind'             => 'suspicious_command',
        'title'            => 'Suspicious command detected',
        'body'             => 'Jane Doe ran a suspicious command: Reverse shell or raw listener.',
        'organizationSlug' => 'acme',
    ]);
});
