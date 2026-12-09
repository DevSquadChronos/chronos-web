<?php

declare(strict_types = 1);

use App\Enums\TimeEntryAdjustmentAction;
use App\Models\JiraProject;
use App\Models\JiraTask;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use App\Models\User;
use Carbon\CarbonImmutable;

use function Pest\Laravel\actingAs;

test('a member fills a gap with a new entry', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($member, $project): void {
        $entry = TimeEntry::query()->sole();

        expect($entry->user_id)->toBe($member->id)
            ->and($entry->project_id)->toBe($project->id)
            ->and($entry->started_at->toIso8601ZuluString('millisecond'))->toBe('2026-09-15T13:00:00.000Z')
            ->and($entry->ended_at->toIso8601ZuluString('millisecond'))->toBe('2026-09-15T14:30:00.000Z')
            ->and($entry->tracked_seconds)->toBe(5400)
            ->and($entry->captured_seconds)->toBe(5400)
            ->and($entry->manually_adjusted_at)->not->toBeNull();
    });
});

test('the creation records the actor, the action and the reason', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project))
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($member, $project): void {
        $adjustment = TimeEntryAdjustment::query()->sole();

        expect($adjustment->action)->toBe(TimeEntryAdjustmentAction::Created)
            ->and($adjustment->user_id)->toBe($member->id)
            ->and($adjustment->reason)->toBe('Tracker was closed during the client call')
            ->and($adjustment->changes)->toEqual([
                'before' => [],
                'after'  => [
                    'started_at' => '2026-09-15T13:00:00.000Z',
                    'ended_at'   => '2026-09-15T14:30:00.000Z',
                    'project_id' => $project->id,
                    'task_id'    => $adjustment->timeEntry->task_id,
                ],
            ]);
    });
});

test('a reason is required to create an entry', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project, ['reason' => '']))
        ->assertSessionHasErrors('reason');

    $organization->run(fn() => expect(TimeEntry::query()->count())->toBe(0));
});

test('an overlap with an existing entry is rejected', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-15T13:30:00Z', '2026-09-15T15:00:00Z');

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project))
        ->assertSessionHasErrors('started_at');

    $organization->run(fn() => expect(TimeEntry::query()->count())->toBe(1));
});

test('a task is required to create an entry', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project, ['task_id' => null]))
        ->assertSessionHasErrors('task_id');

    $organization->run(fn() => expect(TimeEntry::query()->count())->toBe(0));
});

test('an overlap names the entry it collides with', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-15T10:42:00Z', '2026-09-15T12:00:00Z');

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project, [
            'started_at' => '2026-09-15T11:00:00.000Z',
            'ended_at'   => '2026-09-15T13:00:00.000Z',
        ]))
        ->assertSessionHasErrors(['started_at' => 'Overlaps 10:42 AM – 12:00 PM (Notion: DevSquad)']);
});

test('an overlap with a running entry says it is still running', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-15T13:15:00Z', null);

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project))
        ->assertSessionHasErrors(['started_at' => 'Overlaps 1:15 PM – now (Notion: DevSquad)']);
});

test('an overlap names the colliding entry in the member timezone', function (): void {
    $member       = User::factory()->withOrganization()->create(['timezone' => 'America/Sao_Paulo']);
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-15T13:42:00Z', '2026-09-15T15:00:00Z');

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project, [
            'started_at' => '2026-09-15T14:00:00.000Z',
            'ended_at'   => '2026-09-15T16:00:00.000Z',
        ]))
        ->assertSessionHasErrors(['started_at' => 'Overlaps 10:42 AM – 12:00 PM (Notion: DevSquad)']);
});

test('an entry that ends before it starts is rejected', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project, [
            'ended_at' => '2026-09-15T12:00:00.000Z',
        ]))
        ->assertSessionHasErrors('ended_at');
});

test('an entry that leaves the viewed day is rejected', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project, [
            'started_at' => '2026-09-15T23:00:00.000Z',
            'ended_at'   => '2026-09-16T01:00:00.000Z',
        ]))
        ->assertSessionHasErrors('ended_at');
});

test('an entry in the future is rejected', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $tomorrow = CarbonImmutable::now('UTC')->addDay();

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project, [
            'date'       => $tomorrow->toDateString(),
            'started_at' => $tomorrow->setTime(9, 0)->toIso8601ZuluString('millisecond'),
            'ended_at'   => $tomorrow->setTime(10, 0)->toIso8601ZuluString('millisecond'),
        ]))
        ->assertSessionHasErrors('ended_at');
});

test('a project the member is not assigned to is rejected', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;

    $foreign = $organization->run(fn() => Project::factory()->create());

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($foreign))
        ->assertSessionHasErrors('project_id');
});

test('an archived project is rejected', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $organization->run(fn() => $project->archive());

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project))
        ->assertSessionHasErrors('project_id');
});

test('validation messages name the fields the way the page labels them', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project, [
            'project_id' => null,
            'reason'     => '',
        ]))
        ->assertSessionHasErrors([
            'project_id' => 'The project field is required.',
            'reason'     => 'The reason field is required.',
        ]);
});

test('a store with no member still belongs to whoever created it', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($member): void {
        expect(TimeEntry::query()->where('user_id', $member->id)->count())->toBe(1);
    });
});

test('a live jira task can be picked and a retired one is rejected', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    [$live, $retired] = $organization->run(fn() => [
        Task::factory()->fromJira(JiraTask::factory()->for(JiraProject::factory()->linkedTo($project))->create())->create(['project_id' => $project->id]),
        Task::factory()->retiredFromJira()->create(['project_id' => $project->id]),
    ]);

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project, ['task_id' => $retired->id]))
        ->assertSessionHasErrors(['task_id' => 'Pick a task that belongs to the selected project.']);

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project, ['task_id' => $live->id]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($organization->run(fn() => TimeEntry::query()->sole()->task_id))->toBe($live->id);
});

test('a task of a Jira epic is rejected like a retired one', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $epicTask = $organization->run(fn() => Task::factory()->fromJira(JiraTask::factory()->epic()->for(JiraProject::factory()->linkedTo($project))->create())->create(['project_id' => $project->id]));

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project, ['task_id' => $epicTask->id]))
        ->assertSessionHasErrors(['task_id' => 'Pick a task that belongs to the selected project.']);
});
