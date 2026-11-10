<?php

declare(strict_types = 1);

use App\Enums\TimeEntryAdjustmentAction;
use App\Events\TimeEntryChanged;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use Illuminate\Support\Facades\Event;

function apiTimeEntryStoreUrl(Organization $organization): string
{
    return "/api/organizations/{$organization->slug}/time-entries";
}

test('a member adds a manual entry for their own time', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $member);

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->postJson(apiTimeEntryStoreUrl($organization), timeEntryStorePayload($project));

    $response->assertCreated();
    $response->assertJsonPath('entry.started_at', '2026-09-15T13:00:00.000Z');
    $response->assertJsonPath('entry.ended_at', '2026-09-15T14:30:00.000Z');
    $response->assertJsonPath('entry.tracked_seconds', 5400);
    $response->assertJsonPath('entry.project.id', $project->id);
    $response->assertJsonPath('entry.task.title', 'Planning');

    $organization->run(function () use ($member, $response): void {
        $entry = TimeEntry::query()->sole();

        expect($entry->id)->toBe($response->json('entry.id'))
            ->and($entry->user_id)->toBe($member->id)
            ->and($entry->manually_adjusted_at)->not->toBeNull();

        $adjustment = TimeEntryAdjustment::query()->sole();

        expect($adjustment->action)->toBe(TimeEntryAdjustmentAction::Created)
            ->and($adjustment->user_id)->toBe($member->id)
            ->and($adjustment->reason)->toBe('Tracker was closed during the client call');
    });
});

test('the app and the dashboard are told about the new entry', function (): void {
    Event::fake([TimeEntryChanged::class]);

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(apiTimeEntryStoreUrl($organization), timeEntryStorePayload($project))
        ->assertCreated();

    Event::assertDispatched(
        TimeEntryChanged::class,
        fn(TimeEntryChanged $event): bool => $event->userId === $member->id
            && $event->organizationSlug === $organization->slug
            && $event->action === TimeEntryAdjustmentAction::Created,
    );
});

test('a member field is ignored, so the entry is always the caller own', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $colleague    = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(apiTimeEntryStoreUrl($organization), timeEntryStorePayload($project, ['member' => $colleague->id]))
        ->assertCreated();

    $organization->run(fn() => expect(TimeEntry::query()->sole()->user_id)->toBe($member->id));
});

test('the same limits as the web apply', function (array $overrides, string $field): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(apiTimeEntryStoreUrl($organization), timeEntryStorePayload($project, $overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    $organization->run(fn() => expect(TimeEntry::query()->count())->toBe(0));
})->with([
    'no reason'        => [['reason' => ''], 'reason'],
    'end before start' => [['ended_at' => '2026-09-15T12:00:00.000Z'], 'ended_at'],
    'ends in future'   => [['date' => '2099-01-01', 'started_at' => '2099-01-01T09:00:00.000Z', 'ended_at' => '2099-01-01T10:00:00.000Z'], 'ended_at'],
    'outside the day'  => [['ended_at' => '2026-09-16T01:00:00.000Z'], 'ended_at'],
    'no task or name'  => [['task_id' => null], 'task_id'],
]);

test('a project the member is not assigned to is rejected', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $colleague    = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $colleague);

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(apiTimeEntryStoreUrl($organization), timeEntryStorePayload($project))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('project_id');
});

test('an overlap is rejected unless the member asks to overwrite it', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-15T13:30:00Z', '2026-09-15T14:00:00Z', editTimeTaskFor($project));

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(apiTimeEntryStoreUrl($organization), timeEntryStorePayload($project))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('started_at');

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(apiTimeEntryStoreUrl($organization), timeEntryStorePayload($project, ['overwrite' => true]))
        ->assertCreated();

    $organization->run(fn() => expect(TimeEntry::query()->sole()->tracked_seconds)->toBe(5400));
});

test('a one-off task name creates the task with the entry', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(apiTimeEntryStoreUrl($organization), timeEntryStorePayload($project, ['task_id' => null, 'new_task_title' => 'Client call']))
        ->assertCreated()
        ->assertJsonPath('entry.task.title', 'Client call');
});

test('a guest cannot add entries', function (): void {
    $organization = Organization::factory()->create();

    $this->postJson(apiTimeEntryStoreUrl($organization), [])->assertUnauthorized();
});

test('the day is checked in the member profile timezone', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $member->forceFill(['timezone' => 'America/Sao_Paulo'])->save();
    $project = editTimeProjectFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(apiTimeEntryStoreUrl($organization), timeEntryStorePayload($project, [
            'date'       => '2026-09-15',
            'started_at' => '2026-09-16T01:00:00.000Z',
            'ended_at'   => '2026-09-16T02:00:00.000Z',
        ]))
        ->assertCreated();
});

test('the same day is outside the window for a member on UTC', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $member->forceFill(['timezone' => 'UTC'])->save();
    $project = editTimeProjectFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(apiTimeEntryStoreUrl($organization), timeEntryStorePayload($project, [
            'date'       => '2026-09-15',
            'started_at' => '2026-09-16T01:00:00.000Z',
            'ended_at'   => '2026-09-16T02:00:00.000Z',
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('ended_at');
});

test('a deactivated member cannot add entries', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $member);

    OrganizationUser::query()->forMember($organization, $member)->firstOrFail()->deactivate();

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(apiTimeEntryStoreUrl($organization), timeEntryStorePayload($project))
        ->assertForbidden();

    $organization->run(fn() => expect(TimeEntry::query()->count())->toBe(0));
});

test('a task id and a one-off task name cannot be sent together', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(apiTimeEntryStoreUrl($organization), timeEntryStorePayload($project, ['new_task_title' => 'Client call']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('new_task_title');
});

test('a task from another project is rejected', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $member);
    $other        = editTimeProjectFor($organization, $member, 'Other');

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson(apiTimeEntryStoreUrl($organization), timeEntryStorePayload($project, ['task_id' => editTimeTaskFor($other, 'Elsewhere')->id]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('task_id');
});

test('manual entry writes have their own rate limit', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $headers      = tokenHeaderFor($member);

    foreach (range(1, 30) as $attempt) {
        $this->withHeaders($headers)->postJson(apiTimeEntryStoreUrl($organization), [])->assertUnprocessable();
    }

    $this->withHeaders($headers)->postJson(apiTimeEntryStoreUrl($organization), [])->assertTooManyRequests();
});
