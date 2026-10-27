<?php

declare(strict_types = 1);

use App\Enums\AlertNotificationKind;
use App\Events\AlertNotification;
use Illuminate\Support\Facades\Event;

test('a crossing fires one notification with the filled body and task id', function () {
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

test('a jump across two multiples fires once per newly crossed multiple', function () {
    [$organization] = hoursFixture(15000);

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertDispatchedTimes(AlertNotification::class, 2);
    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $event): bool => str_contains($event->body, 'added 2h to'));
    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $event): bool => str_contains($event->body, 'added 4h to'));
});

test('a second sweep with no new time stays silent', function () {
    [$organization] = hoursFixture(7200);

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);
    runEvaluate($organization);

    Event::assertDispatchedTimes(AlertNotification::class, 1);
});

test('a paused alert never fires', function () {
    [$organization] = hoursFixture(7200, active: false);

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertNotDispatched(AlertNotification::class);
});
