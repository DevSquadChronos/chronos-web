<?php

declare(strict_types = 1);

use App\Actions\TeamSummary\ResolveTeamSummaryRecipients;
use App\Models\Organization;
use App\Notifications\WeeklyTeamSummary;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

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

test('an organization that fails is logged and does not stop the next one', function (): void {
    $broken                                                                     = summaryOrganization()['organization'];
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();
    summaryWorkWeek($organization, summaryMember($organization, 'Pia Dev'), $project);
    Notification::fake();
    Log::spy();

    $resolver = app(ResolveTeamSummaryRecipients::class);
    $this->mock(ResolveTeamSummaryRecipients::class)->shouldReceive('handle')
        ->andReturnUsing(fn(Organization $current) => $current->is($broken) ? throw new RuntimeException('bad data') : $resolver->handle($current));

    summarySend();

    Notification::assertSentTo($admin, WeeklyTeamSummary::class);
    Log::shouldHaveReceived('error')->withArgs(fn(string $message, array $context) => $message === 'team-summaries:send failed for organization'
        && $context['organization_id'] === $broken->id)->once();
});
