<?php

declare(strict_types = 1);

use App\Http\Requests\TimeEntries\ShowDayRequest;
use App\Models\Organization;
use App\Models\TimeEntry;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('the edit time project picker lists only the projects of the organization being viewed', function (): void {
    $first  = Organization::factory()->create();
    $second = Organization::factory()->create();
    $member = activeMemberOf($first);

    $second->users()->attach($member, ['role_id' => $second->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $ownProject = editTimeProjectFor($first, $member, 'First organization project');
    editTimeProjectFor($second, $member, 'Second organization project');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($first))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('projects', 1)
            ->where('projects.0.id', $ownProject->id));
});

test('a time entry cannot be created for a project of another organization the member belongs to', function (): void {
    $first  = Organization::factory()->create();
    $second = Organization::factory()->create();
    $member = activeMemberOf($first);

    $second->users()->attach($member, ['role_id' => $second->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    editTimeProjectFor($first, $member);
    $otherProject = editTimeProjectFor($second, $member);

    actingAs($member)
        ->post(timeEntryStoreUrl($first), timeEntryStorePayload($otherProject))
        ->assertSessionHasErrors('project_id');

    $first->run(fn() => expect(TimeEntry::query()->count())->toBe(0));
    $second->run(fn() => expect(TimeEntry::query()->count())->toBe(0));
});
