<?php

declare(strict_types = 1);

use App\Actions\Alerts\EvaluateAlerts;
use App\Enums\AlertNotificationKind;
use App\Enums\AlertRecipient;
use App\Events\AlertNotification;
use App\Models\Alert;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/** @return array{App\Models\Organization, User, Alert, Task} */
function hoursFixture(int $trackedSeconds, float $everyHours = 2, bool $active = true): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    [$alert, $task] = $organization->run(function () use ($organization, $member, $trackedSeconds, $everyHours, $active) {
        $project = Project::factory()->create(['name' => 'Design']);

        DB::table('project_user')->insert([
            'organization_id' => $organization->id,
            'project_id'      => $project->id,
            'user_id'         => $member->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        $task = Task::factory()->create(['project_id' => $project->id, 'title' => 'Design system audit']);

        $factory = Alert::factory()->hourly($everyHours)->notifying(AlertRecipient::Member);
        $alert   = ($active ? $factory : $factory->paused())->create([
            'name'    => 'Hourly check-in',
            'message' => 'You have added {hours} to {task}. Keep the description up to date.',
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

function runEvaluate(App\Models\Organization $organization): int
{
    return $organization->run(fn(): int => app(EvaluateAlerts::class)->handle());
}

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
    [$organization] = hoursFixture(15000); // 4h10 with every = 2h -> multiples 1 and 2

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
