<?php

declare(strict_types = 1);

use App\Events\AlertNotification;
use App\Models\AlertNotification as AlertNotificationModel;
use Illuminate\Support\Facades\Event;

use function Pest\Laravel\artisan;

test('the sweep keeps each organization\'s crossings, recipients and ledger to itself', function (): void {
    [$organizationA, $memberA] = hoursFixture(7200);
    [$organizationB, $memberB] = hoursFixture(7200);

    Event::fake([AlertNotification::class]);

    artisan('alerts:evaluate')->assertSuccessful();

    Event::assertDispatchedTimes(AlertNotification::class, 2);

    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $event): bool => $event->recipientId === $memberA->id
        && $event->organizationSlug === $organizationA->slug);
    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $event): bool => $event->recipientId === $memberB->id
        && $event->organizationSlug === $organizationB->slug);

    Event::assertNotDispatched(AlertNotification::class, fn(AlertNotification $event): bool => $event->recipientId === $memberA->id
        && $event->organizationSlug === $organizationB->slug);

    expect($organizationA->run(fn(): int => AlertNotificationModel::query()->count()))->toBe(1)
        ->and($organizationB->run(fn(): int => AlertNotificationModel::query()->count()))->toBe(1);
});
