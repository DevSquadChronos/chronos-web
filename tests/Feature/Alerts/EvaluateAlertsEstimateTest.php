<?php

declare(strict_types = 1);

use App\Enums\AlertNotificationKind;
use App\Enums\AlertRecipient;
use App\Events\AlertNotification;
use App\Models\Alert;
use App\Models\AlertNotification as AlertNotificationModel;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;

use Illuminate\Support\Facades\Event;

/**
 * @param array<int, int> $thresholds
 * @return array{App\Models\Organization, User, Alert, Task}
 */
function estimateFixture(int $trackedSeconds, ?int $estimateSeconds, array $thresholds = [50, 80, 100]): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    [$alert, $task] = $organization->run(function () use ($organization, $member, $trackedSeconds, $estimateSeconds, $thresholds) {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            'organization_id' => $organization->id,
            'project_id'      => $project->id,
            'user_id'         => $member->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        $taskFactory = Task::factory()->state(['project_id' => $project->id, 'title' => 'API cleanup']);
        $task        = ($estimateSeconds === null ? $taskFactory : $taskFactory->withEstimate($estimateSeconds))->create();

        $alert = Alert::factory()->estimate($thresholds)->notifying(AlertRecipient::Member)->create([
            'name'    => 'Estimate warning',
            'message' => 'You have used {percent} of the {estimate} estimate for {task}.',
        ]);

        TimeEntry::factory()->create([
            'project_id'       => $project->id,
            'task_id'          => $task->id,
            'user_id'          => $member->id,
            'tracked_seconds'  => $trackedSeconds,
            'captured_seconds' => $trackedSeconds,
        ]);

        return [$alert, $task];
    });

    return [$organization, $member, $alert, $task];
}

test('fires at the reached threshold with the filled body and task id', function (): void {
    [$organization, $member, , $task] = estimateFixture(28800, 36000, [80]);

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertDispatchedTimes(AlertNotification::class, 1);
    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $event): bool => $event->recipientId === $member->id
        && $event->kind === AlertNotificationKind::TaskEstimate
        && $event->taskId === $task->id
        && $event->body === 'You have used 80% of the 10h estimate for API cleanup.');
});

test('fires once for the highest reached threshold and records the lower ones silently', function (): void {
    [$organization, $member, $alert, $task] = estimateFixture(30600, 36000, [50, 80, 100]);

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertDispatchedTimes(AlertNotification::class, 1);
    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $event): bool => str_contains($event->body, 'used 80%'));

    $keys = $organization->run(fn(): array => AlertNotificationModel::query()
        ->where('alert_id', $alert->id)
        ->where('user_id', $member->id)
        ->pluck('crossing_key')
        ->all());

    expect($keys)->toEqualCanonicalizing(["t{$task->id}:th:50", "t{$task->id}:th:80"]);
});

test('skips a task without an estimate', function (): void {
    [$organization] = estimateFixture(28800, null, [50]);

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertNotDispatched(AlertNotification::class);
});

test('stays silent when nothing was reached or no threshold is set', function (array $thresholds): void {
    [$organization] = estimateFixture(3600, 36000, $thresholds);

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertNotDispatched(AlertNotification::class);
})->with(['below the lowest threshold' => [[50, 80]], 'no threshold' => [[]]]);

test('a second sweep with no new time stays silent', function (): void {
    [$organization] = estimateFixture(28800, 36000, [80]);

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);
    runEvaluate($organization);

    Event::assertDispatchedTimes(AlertNotification::class, 1);
});

test('delivers the estimate alert in the recipient language', function (): void {
    [$organization, $member, $alert] = estimateFixture(28800, 36000, [80]);

    $member->update(['language' => App\Enums\Language::Es]);
    $organization->run(fn() => $alert->update([
        'name_translations'    => ['es' => 'Aviso de estimación'],
        'message_translations' => ['es' => 'Has usado {percent} de la estimación de {task}.'],
    ]));

    Event::fake([AlertNotification::class]);

    runEvaluate($organization);

    Event::assertDispatched(AlertNotification::class, fn(AlertNotification $event): bool => $event->title === 'Aviso de estimación'
        && $event->body === 'Has usado 80% de la estimación de API cleanup.');
});
