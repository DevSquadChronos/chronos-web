<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\TimeEntry;
use App\Support\DefaultOrganizationRoles;

test('a member cannot add an entry to an organization they do not belong to', function (): void {
    $home    = Organization::factory()->create();
    $foreign = Organization::factory()->create();
    $member  = activeMemberOf($home);
    $project = editTimeProjectFor($foreign, activeMemberOf($foreign));

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson("/api/organizations/{$foreign->slug}/time-entries", timeEntryStorePayload($project))
        ->assertForbidden();

    $foreign->run(fn() => expect(TimeEntry::query()->count())->toBe(0));
});

test('a member cannot edit their own entry through another organization', function (): void {
    $home   = Organization::factory()->create();
    $other  = Organization::factory()->create();
    $member = activeMemberOf($home);
    $other->users()->attach($member, ['role_id' => $other->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $project = editTimeProjectFor($home, $member);
    $entry   = editTimeEntryFor($home, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T12:00:00Z', editTimeTaskFor($project));

    $this->withHeaders(tokenHeaderFor($member))
        ->putJson("/api/organizations/{$other->slug}/time-entries/{$entry->id}", [
            'date'       => '2026-09-15',
            'started_at' => '2026-09-15T09:00:00.000Z',
            'ended_at'   => '2026-09-15T10:00:00.000Z',
            'project_id' => $project->id,
            'task_id'    => editTimeTaskFor($project)->id,
            'reason'     => 'Wrong organization',
            'version'    => $entry->updated_at->toIso8601ZuluString('millisecond'),
        ])
        ->assertNotFound();

    $home->run(fn() => expect($entry->refresh()->tracked_seconds)->toBe(10800));
});
