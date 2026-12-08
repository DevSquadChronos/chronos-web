<?php

declare(strict_types = 1);

use App\Enums\AlertNotificationKind;
use App\Enums\AlertRecipient;
use App\Events\AlertNotification;
use App\Models\Activity;
use App\Models\Alert;
use App\Models\AlertNotification as AlertNotificationRecord;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/** @return array{App\Models\Organization, User, Alert} */
function idleFixture(int $trackedSeconds, int $idleSamples, int $startHour = 2): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $alert = $organization->run(function () use ($organization, $member, $trackedSeconds, $idleSamples, $startHour) {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            'organization_id' => $organization->id,
            'project_id'      => $project->id,
            'user_id'         => $member->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        $task  = Task::factory()->create(['project_id' => $project->id]);
        $start = now()->startOfDay()->addHours($startHour);

        TimeEntry::factory()->create([
            'project_id'       => $project->id,
            'task_id'          => $task->id,
            'user_id'          => $member->id,
            'started_at'       => $start,
            'ended_at'         => $start->copy()->addSeconds($trackedSeconds),
            'tracked_seconds'  => $trackedSeconds,
            'captured_seconds' => $trackedSeconds,
        ]);

        $session = TrackingSession::factory()->startedBy($member)->create(['task_id' => $task->id]);

        $sampleStart = now()->startOfDay()->addHours($startHour + 1);

        for ($offset = 0; $offset < $idleSamples; $offset++) {
            Activity::factory()->idle()->forSession($session)->at($sampleStart->copy()->addSeconds($offset * 60))->create();
        }

        return Alert::factory()->idle(20, 2)->notifying(AlertRecipient::Member)->create([
            'name'    => 'Idle check',
            'message' => 'Your idle time today is {idle}. Pause the timer.',
        ]);
    });

    return [$organization, $member, $alert];
}

test('fires once above the threshold after enough tracked time, with no task id', function (): void {
    [$organization, $member] = idleFixture(14400, 50);

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertDispatchedTimes(AlertNotification::class, 1);
    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $event): bool => $event->recipientId === $member->id
        && $event->kind === AlertNotificationKind::IdleTime
        && $event->taskId === null
        && $event->body === 'Your idle time today is 21%. Pause the timer.');
});

test('stays silent below the start-checking-after floor', function (): void {
    [$organization] = idleFixture(3600, 50);

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertNotDispatched(AlertNotification::class);
});

test('stays silent below the idle threshold', function (): void {
    [$organization] = idleFixture(14400, 10);

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertNotDispatched(AlertNotification::class);
});

test('a second sweep the same day stays silent', function (): void {
    [$organization] = idleFixture(14400, 50);

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);
    runEvaluate($organization);

    Event::assertDispatchedTimes(AlertNotification::class, 1);
});

test('today and the dedupe key follow the organization timezone, not the member timezone', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-10 23:30:00', 'UTC'));

    [$organization, $member] = idleFixture(14400, 50, 12);

    $organization->forceFill(['timezone' => 'America/Sao_Paulo'])->save();
    $member->forceFill(['timezone' => 'Asia/Tokyo'])->save();

    Event::fake([AlertNotification::class]);

    runEvaluate($organization->refresh());

    Event::assertDispatchedTimes(AlertNotification::class, 1);

    $organization->run(function () use ($member): void {
        expect(AlertNotificationRecord::query()->where('user_id', $member->id)->pluck('crossing_key')->all())
            ->toBe(['day:2026-06-10']);
    });
});

test('pto time does not dilute the idle share of worked time', function (): void {
    [$organization, $member] = idleFixture(7200, 25);

    $organization->run(function () use ($member): void {
        $start = now()->startOfDay();

        TimeEntry::factory()->pto()->forUser($member->id)->create([
            'started_at'       => $start,
            'ended_at'         => $start->copy()->addHours(8),
            'tracked_seconds'  => 28800,
            'captured_seconds' => 28800,
        ]);
    });

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertDispatchedTimes(AlertNotification::class, 1);
    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $event): bool => $event->kind === AlertNotificationKind::IdleTime
        && $event->body === 'Your idle time today is 21%. Pause the timer.');
});

test('a day with only pto never fires the idle alert', function (): void {
    [$organization, $member] = idleFixture(0, 0);

    $organization->run(function () use ($member): void {
        $start = now()->startOfDay();

        TimeEntry::factory()->pto()->forUser($member->id)->create([
            'started_at'       => $start,
            'ended_at'         => $start->copy()->addHours(8),
            'tracked_seconds'  => 28800,
            'captured_seconds' => 28800,
        ]);
    });

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertNotDispatched(AlertNotification::class);
});

test('delivers the idle alert in the recipient language', function (): void {
    [$organization, $member, $alert] = idleFixture(14400, 50);

    $member->update(['language' => App\Enums\Language::Pt]);
    $organization->run(fn() => $alert->update([
        'name_translations'    => ['pt' => 'Verificação de inatividade'],
        'message_translations' => ['pt' => 'Seu tempo ocioso hoje é {idle}.'],
    ]));

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $event): bool => $event->title === 'Verificação de inatividade'
        && str_starts_with($event->body, 'Seu tempo ocioso hoje é ')
        && str_ends_with($event->body, '%.'));
});
