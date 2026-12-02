<?php

declare(strict_types = 1);

use App\Support\DefaultOrganizationRoles;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;

test('one recipient failing does not stop the others and can be retried on the next run', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    $owner = summaryMember($organization, 'Olivia Owner', DefaultOrganizationRoles::OWNER);
    summaryWorkWeek($organization, summaryMember($organization, 'Pia Dev'), $project);

    $delivered = [];

    Event::listen(NotificationSending::class, function (NotificationSending $event) use ($admin): void {
        if ($event->notifiable->is($admin)) {
            throw new RuntimeException('Mail server unavailable');
        }
    });
    Event::listen(NotificationSent::class, function (NotificationSent $event) use (&$delivered): void {
        $delivered[] = $event->notifiable->id;
    });
    Log::spy();

    summarySend();

    expect($delivered)->toBe([$owner->id])
        ->and(Cache::has("weekly-team-summary:{$organization->id}:{$admin->id}:2026-11-16"))->toBeFalse()
        ->and(Cache::has("weekly-team-summary:{$organization->id}:{$owner->id}:2026-11-16"))->toBeTrue();

    Log::shouldHaveReceived('error')
        ->withArgs(fn(string $message, array $context) => $message === 'team-summaries:send failed for recipient'
            && $context['organization_id'] === $organization->id
            && $context['user_id'] === $admin->id)
        ->atLeast()->once();
});
