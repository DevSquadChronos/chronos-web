<?php

declare(strict_types = 1);

use App\Events\AlertNotification;
use Illuminate\Support\Facades\Event;

use function Pest\Laravel\artisan;

test('the scheduled command evaluates active alerts and dispatches notifications', function () {
    [$organization, $member] = hoursFixture(7200);

    Event::fake([AlertNotification::class]);

    artisan('alerts:evaluate')->assertSuccessful();

    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $event): bool => $event->recipientId === $member->id
        && $event->organizationSlug === $organization->slug);
});
