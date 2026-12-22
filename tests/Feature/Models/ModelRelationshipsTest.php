<?php

declare(strict_types = 1);

use App\Models\Activity;
use App\Models\Alert;
use App\Models\AlertNotification;
use App\Models\Device;
use App\Models\DeviceCheckIn;
use App\Models\GitRemoteEvent;
use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\JiraTask;
use App\Models\Organization;
use App\Models\OrganizationAllowedDomain;
use App\Models\OrganizationUser;
use App\Models\Project;
use App\Models\ProjectUser;
use App\Models\Screenshot;
use App\Models\SigningKey;
use App\Models\Task;
use App\Models\TaskPin;
use App\Models\Timebox;
use App\Models\TimeDoctorConnection;
use App\Models\TimeEntry;
use App\Models\TrackingCommand;
use App\Models\TrackingSession;
use App\Models\TrackingSessionPeriod;
use App\Models\UsbDeviceEvent;
use App\Models\User;

test('a record knows the person it belongs to', function (string $model): void {
    Organization::factory()->create()->run(function () use ($model): void {
        $person = User::factory()->create();

        $record = $model::factory()->create(['user_id' => $person->id]);

        expect($record->user->is($person))->toBeTrue();
    });
})->with([
    'device'           => [Device::class],
    'git remote event' => [GitRemoteEvent::class],
    'project member'   => [ProjectUser::class],
    'task pin'         => [TaskPin::class],
    'timebox'          => [Timebox::class],
    'tracking command' => [TrackingCommand::class],
    'usb device event' => [UsbDeviceEvent::class],
]);

test('a record knows the task it belongs to', function (string $model): void {
    Organization::factory()->create()->run(function () use ($model): void {
        $task = Task::factory()->create();

        $record = $model::factory()->create(['task_id' => $task->id]);

        expect($record->task->is($task))->toBeTrue();
    });
})->with([
    'task pin'         => [TaskPin::class],
    'tracking command' => [TrackingCommand::class],
]);

test('a project member and a linked jira project know their project', function (): void {
    Organization::factory()->create()->run(function (): void {
        $project = Project::factory()->create();

        expect(ProjectUser::factory()->create(['project_id' => $project->id])->project->is($project))->toBeTrue()
            ->and(JiraProject::factory()->linkedTo($project)->create()->project->is($project))->toBeTrue();
    });
});

test('an alert notification knows its alert', function (): void {
    Organization::factory()->create()->run(function (): void {
        $alert = Alert::factory()->create();

        expect(AlertNotification::factory()->create(['alert_id' => $alert->id])->alert->is($alert))->toBeTrue();
    });
});

test('a jira project lists only its own tasks', function (): void {
    Organization::factory()->create()->run(function (): void {
        $connection        = JiraConnection::factory()->create();
        [$project, $other] = JiraProject::factory()->for($connection)->count(2)->create();
        $jiraTask          = JiraTask::factory()->for($project)->create();
        JiraTask::factory()->for($other)->create();

        expect($project->jiraTasks->modelKeys())->toBe([$jiraTask->id]);
    });
});

test('a device lists only its own check-ins', function (): void {
    Organization::factory()->create()->run(function (): void {
        $device  = Device::factory()->create();
        $checkIn = DeviceCheckIn::factory()->create(['device_id' => $device->id]);
        DeviceCheckIn::factory()->create();

        expect($device->checkIns->modelKeys())->toBe([$checkIn->id]);
    });
});

test('a tracking session lists only its own activity', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        [$session, $other] = TrackingSession::factory()->startedBy($member)->count(2)->create();
        $activity          = Activity::factory()->create(['tracking_session_id' => $session->id]);
        Activity::factory()->create(['tracking_session_id' => $other->id]);

        expect($session->activities->modelKeys())->toBe([$activity->id])
            ->and($activity->trackingSession->is($session))->toBeTrue();
    });
});

test('a screenshot is reached from its time entry and its timer period', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        $entry      = TimeEntry::factory()->forUser($member->id)->create();
        $period     = TrackingSessionPeriod::factory()->for(TrackingSession::factory()->startedBy($member))->create(['time_entry_id' => $entry->id]);
        $screenshot = Screenshot::factory()->forEntry($entry)->create(['tracking_session_period_id' => $period->id]);

        expect($entry->screenshots->modelKeys())->toBe([$screenshot->id])
            ->and($period->screenshots->modelKeys())->toBe([$screenshot->id])
            ->and($period->timeEntry->is($entry))->toBeTrue()
            ->and($screenshot->trackingSessionPeriod->is($period))->toBeTrue();
    });
});

test('the time doctor connection of an organization is reached from outside it', function (): void {
    $organization = Organization::factory()->create();
    $connection   = $organization->run(fn() => TimeDoctorConnection::factory()->create());
    $other        = Organization::factory()->create();

    expect($other->run(fn() => $organization->timeDoctorConnection->is($connection)))->toBeTrue()
        ->and($other->timeDoctorConnection)->toBeNull();
});

test('an allowed domain knows its organization', function (): void {
    $organization = Organization::factory()->create();
    $domain       = $organization->run(fn() => OrganizationAllowedDomain::factory()->create());

    expect($domain->organization->is($organization))->toBeTrue();
});

test('a membership knows the manager it reports to', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $manager      = activeMemberOf($organization);
    $membership   = OrganizationUser::query()->forMember($organization, $member)->firstOrFail();
    $membership->forceFill(['reports_to_user_id' => $manager->id])->save();

    expect($membership->reportsTo->is($manager))->toBeTrue();
});

test('a user knows their signing key', function (): void {
    $key = SigningKey::factory()->create();
    SigningKey::factory()->create();

    expect($key->user->signingKey->is($key))->toBeTrue();
});
