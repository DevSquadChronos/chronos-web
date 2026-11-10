<?php

declare(strict_types = 1);

use App\Enums\TimeEntryAdjustmentAction;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Project;
use App\Models\Screenshot;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use Carbon\CarbonImmutable;

function apiTimeEntryUpdateUrl(Organization $organization, TimeEntry | int $entry): string
{
    $id = $entry instanceof TimeEntry ? $entry->id : $entry;

    return "/api/organizations/{$organization->slug}/time-entries/{$id}";
}

/** @return array<string, mixed> */
function apiTimeEntryUpdatePayload(Project $project, TimeEntry $entry, array $overrides = []): array
{
    return [
        'version'    => $entry->updated_at->toIso8601ZuluString('millisecond'),
        'date'       => '2026-09-15',
        'started_at' => '2026-09-15T09:00:00.000Z',
        'ended_at'   => '2026-09-15T10:00:00.000Z',
        'project_id' => $project->id,
        'task_id'    => editTimeTaskFor($project)->id,
        'reason'     => 'The tracker kept running through lunch',
        ...$overrides,
    ];
}

test('a member edits their own entry', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $member);
    $entry        = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T12:00:00Z', editTimeTaskFor($project));

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->putJson(apiTimeEntryUpdateUrl($organization, $entry), apiTimeEntryUpdatePayload($project, $entry));

    $response->assertOk();
    $response->assertJsonPath('entry.id', $entry->id);
    $response->assertJsonPath('entry.ended_at', '2026-09-15T10:00:00.000Z');
    $response->assertJsonPath('entry.tracked_seconds', 3600);

    $organization->run(function () use ($entry, $member): void {
        expect($entry->refresh()->tracked_seconds)->toBe(3600);

        $adjustment = TimeEntryAdjustment::query()->sole();

        expect($adjustment->action)->toBe(TimeEntryAdjustmentAction::Updated)
            ->and($adjustment->user_id)->toBe($member->id)
            ->and($adjustment->reason)->toBe('The tracker kept running through lunch');
    });
});

test('a running entry cannot be edited', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $member);
    $entry        = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', null, editTimeTaskFor($project));

    $this->withHeaders(tokenHeaderFor($member))
        ->putJson(apiTimeEntryUpdateUrl($organization, $entry), apiTimeEntryUpdatePayload($project, $entry))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('ended_at');
});

test('a reason is required to edit an entry', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $member);
    $entry        = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T12:00:00Z', editTimeTaskFor($project));

    $this->withHeaders(tokenHeaderFor($member))
        ->putJson(apiTimeEntryUpdateUrl($organization, $entry), apiTimeEntryUpdatePayload($project, $entry, ['reason' => '']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('reason');
});

test('an entry that belongs to someone else is not found', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $colleague    = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $colleague);
    $entry        = editTimeEntryFor($organization, $colleague, $project, '2026-09-15T09:00:00Z', '2026-09-15T12:00:00Z', editTimeTaskFor($project));

    $this->withHeaders(tokenHeaderFor($member))
        ->putJson(apiTimeEntryUpdateUrl($organization, $entry), apiTimeEntryUpdatePayload($project, $entry))
        ->assertNotFound();

    $organization->run(fn() => expect($entry->refresh()->tracked_seconds)->toBe(10800));
});

test('an unknown entry is not found', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $member);
    $entry        = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T12:00:00Z', editTimeTaskFor($project));

    $this->withHeaders(tokenHeaderFor($member))
        ->putJson(apiTimeEntryUpdateUrl($organization, 999999), apiTimeEntryUpdatePayload($project, $entry))
        ->assertNotFound();
});

test('an entry changed since it was read is not overwritten', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $member);
    $entry        = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T12:00:00Z', editTimeTaskFor($project));
    $payload      = apiTimeEntryUpdatePayload($project, $entry);

    $this->travel(5)->seconds();
    $organization->run(fn() => $entry->forceFill(['tracked_seconds' => 9000])->save());

    $this->withHeaders(tokenHeaderFor($member))
        ->putJson(apiTimeEntryUpdateUrl($organization, $entry), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('version');

    $organization->run(fn() => expect($entry->refresh()->tracked_seconds)->toBe(9000));
});

test('the version to send back comes with every entry', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $member);
    $entry        = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T12:00:00Z', editTimeTaskFor($project));

    $this->withHeaders(tokenHeaderFor($member))
        ->getJson("/api/organizations/{$organization->slug}/time-entries?from=2026-09-15T00:00:00.000Z&to=2026-09-16T00:00:00.000Z")
        ->assertOk()
        ->assertJsonPath('entries.0.version', $entry->updated_at->toIso8601ZuluString('millisecond'));
});

test('an entry added through the API can be edited with the version it came back with', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $member);
    $headers      = tokenHeaderFor($member);

    $created = $this->withHeaders($headers)
        ->postJson("/api/organizations/{$organization->slug}/time-entries", timeEntryStorePayload($project))
        ->assertCreated();

    $this->withHeaders($headers)
        ->putJson(apiTimeEntryUpdateUrl($organization, $created->json('entry.id')), [
            'date'       => '2026-09-15',
            'started_at' => '2026-09-15T13:00:00.000Z',
            'ended_at'   => '2026-09-15T14:00:00.000Z',
            'project_id' => $project->id,
            'task_id'    => $created->json('entry.task.id'),
            'reason'     => 'Shorter than I thought',
            'version'    => $created->json('entry.version'),
        ])
        ->assertOk()
        ->assertJsonPath('entry.tracked_seconds', 3600);
});

test('a version is required to edit', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $member);
    $entry        = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T12:00:00Z', editTimeTaskFor($project));
    $payload      = apiTimeEntryUpdatePayload($project, $entry);

    unset($payload['version']);

    $this->withHeaders(tokenHeaderFor($member))
        ->putJson(apiTimeEntryUpdateUrl($organization, $entry), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('version');
});

test('overwrite on edit replaces the overlapped time but never the entry being edited', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $member);
    $task         = editTimeTaskFor($project);
    $entry        = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z', $task);
    $neighbour    = editTimeEntryFor($organization, $member, $project, '2026-09-15T10:00:00Z', '2026-09-15T11:00:00Z', $task);

    $this->withHeaders(tokenHeaderFor($member))
        ->putJson(apiTimeEntryUpdateUrl($organization, $entry), apiTimeEntryUpdatePayload($project, $entry, [
            'ended_at' => '2026-09-15T10:30:00.000Z',
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('started_at');

    $this->withHeaders(tokenHeaderFor($member))
        ->putJson(apiTimeEntryUpdateUrl($organization, $entry), apiTimeEntryUpdatePayload($project, $entry, [
            'ended_at'  => '2026-09-15T10:30:00.000Z',
            'overwrite' => true,
        ]))
        ->assertOk()
        ->assertJsonPath('entry.tracked_seconds', 5400);

    $organization->run(function () use ($entry, $neighbour): void {
        expect(TimeEntry::query()->whereKey($entry->id)->exists())->toBeTrue()
            ->and($neighbour->fresh()?->started_at?->toIso8601ZuluString())->not->toBe('2026-09-15T10:00:00Z');
    });
});

test('the answer says how many screenshots now fall outside the entry', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $member);
    $entry        = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T12:00:00Z', editTimeTaskFor($project));

    $organization->run(function () use ($entry): void {
        foreach (['2026-09-15T09:30:00Z', '2026-09-15T10:30:00Z', '2026-09-15T11:30:00Z'] as $capturedAt) {
            Screenshot::factory()->create(['time_entry_id' => $entry->id, 'captured_at' => CarbonImmutable::parse($capturedAt)]);
        }
    });

    $this->withHeaders(tokenHeaderFor($member))
        ->putJson(apiTimeEntryUpdateUrl($organization, $entry), apiTimeEntryUpdatePayload($project, $entry))
        ->assertOk()
        ->assertJsonPath('meta.screenshots_outside_range', 2);
});

test('a deactivated member cannot edit entries', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $member);
    $entry        = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T12:00:00Z', editTimeTaskFor($project));

    OrganizationUser::query()->forMember($organization, $member)->firstOrFail()->deactivate();

    $this->withHeaders(tokenHeaderFor($member))
        ->putJson(apiTimeEntryUpdateUrl($organization, $entry), apiTimeEntryUpdatePayload($project, $entry))
        ->assertForbidden();
});
