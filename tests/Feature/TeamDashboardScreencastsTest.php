<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Screenshot;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/** @param array<string, mixed> $attributes */
function teamCapture(Organization $organization, User $person, string $capturedAtUtc, array $attributes = [], ?Project $project = null): Screenshot
{
    $capturedAt = CarbonImmutable::parse($capturedAtUtc, 'UTC');

    $entry = userDashboardEntry($organization, $person, $capturedAt->subMinutes(5), 1800, $project instanceof Project ? ['project_id' => $project->id] : []);

    return $organization->run(fn() => Screenshot::factory()->create([
        'time_entry_id' => $entry->id,
        'captured_at'   => $capturedAt,
        ...$attributes,
    ]));
}

function teamScreencastsLead(): User
{
    return teamLead(['timezone' => 'UTC']);
}

/**
 * @param array<string, mixed> $query
 *
 * @return array<int, int>
 */
function teamScreencastIds(User $viewer, array $query = []): array
{
    return array_column(teamDashboardSlot($viewer, 'recentScreencasts', $query)['data'], 'id');
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 20:00:00', 'UTC'));
});

test('each person shows their latest screencast, newest first, at most six', function (): void {
    $lead         = teamScreencastsLead();
    $organization = $lead->currentOrganization;

    $latest = collect(range(1, 7))->map(function (int $n) use ($organization) {
        $person = activeMemberOf($organization);

        teamCapture($organization, $person, sprintf('2026-10-07 %02d:00:00', 8 + $n));

        return teamCapture($organization, $person, sprintf('2026-10-07 %02d:30:00', 8 + $n));
    });

    leadEveryProject($lead);

    expect(teamScreencastIds($lead))->toBe($latest->reverse()->take(6)->pluck('id')->values()->all());
});

test('a screencast carries the capture fields and the person', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('screenshots/example.png', 'fake-bytes');

    $lead         = teamScreencastsLead();
    $organization = $lead->currentOrganization;
    $person       = activeMemberOf($organization);
    $person->update(['name' => 'Paula Person', 'avatar' => 'https://example.com/paula.png']);

    $capture = teamCapture($organization, $person, '2026-10-07 08:10:00', [
        'disk'                      => 'local',
        'path'                      => 'screenshots/example.png',
        'display_index'             => 1,
        'keyboard_activity_percent' => 40,
        'mouse_activity_percent'    => 70,
    ]);

    leadEveryProject($lead);

    $item = teamDashboardSlot($lead, 'recentScreencasts')['data'][0];

    expect(array_keys($item))->toBe(['id', 'displayIndex', 'capturedAt', 'thumbnailUrl', 'keyboardActivityPercent', 'mouseActivityPercent', 'durationSeconds', 'keystrokes', 'mouseMovements', 'person'])
        ->and($item['id'])->toBe($capture->id)
        ->and($item['capturedAt'])->toBe('2026-10-07T08:10:00.000Z')
        ->and($item['thumbnailUrl'])->toContain('screenshots/example.png?expiration=')
        ->and($item['keyboardActivityPercent'])->toBe(40)
        ->and($item['mouseActivityPercent'])->toBe(70)
        ->and($item['person'])->toBe(['id' => $person->id, 'name' => 'Paula Person', 'avatar' => 'https://example.com/paula.png']);
});

test('deleted screencasts, screencasts of deleted entries and screencasts outside the window are excluded', function (): void {
    $lead         = teamScreencastsLead();
    $organization = $lead->currentOrganization;
    $first        = activeMemberOf($organization);
    $second       = activeMemberOf($organization);

    $kept = teamCapture($organization, $first, '2026-10-07 08:10:00');
    teamCapture($organization, $first, '2026-10-07 09:10:00', ['deleted_at' => now()]);
    teamCapture($organization, $first, '2026-10-06 23:59:00');

    $orphan = teamCapture($organization, $second, '2026-10-07 10:10:00');
    $organization->run(fn() => TimeEntry::query()->whereKey($orphan->time_entry_id)->delete());

    leadEveryProject($lead);

    expect(teamScreencastIds($lead))->toBe([$kept->id]);
});

test('only the selected people are listed', function (): void {
    $lead         = teamScreencastsLead();
    $organization = $lead->currentOrganization;
    $first        = activeMemberOf($organization);
    $second       = activeMemberOf($organization);

    $kept = teamCapture($organization, $first, '2026-10-07 08:10:00');
    teamCapture($organization, $second, '2026-10-07 09:10:00');

    leadEveryProject($lead);

    expect(teamScreencastIds($lead, ['people' => [$first->id]]))->toBe([$kept->id]);
});

test('a manager never receives the owner screencasts', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $member       = activeMemberOf($organization);
    $manager->update(['current_organization_id' => $organization->id]);

    teamCapture($organization, $owner, '2026-10-07 09:10:00');
    $kept = teamCapture($organization, $member, '2026-10-07 08:10:00');

    leadEveryProject($manager, $organization);

    expect(teamScreencastIds($manager))->toBe([$kept->id])
        ->and(teamScreencastIds($manager, ['people' => [$owner->id]]))->toBeEmpty();
});

test('a manager never receives screencasts on projects outside their own, even for a project peer', function (): void {
    $lead         = teamScreencastsLead();
    $organization = $lead->currentOrganization;
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $peer         = activeMemberOf($organization);
    $manager->update(['current_organization_id' => $organization->id]);

    [$own, $other] = $organization->run(fn() => [Project::factory()->create(), Project::factory()->create()]);

    attachToProject($organization, $own, $manager);
    attachToProject($organization, $own, $peer);

    $kept = teamCapture($organization, $peer, '2026-10-07 08:10:00', [], $own);
    teamCapture($organization, $peer, '2026-10-07 09:10:00', [], $other);

    expect(teamScreencastIds($manager))->toBe([$kept->id]);
});

test('a viewer without team screencast access gets neither the flag nor the section', function (OrganizationPermission $revoked): void {
    $lead         = teamScreencastsLead();
    $organization = $lead->currentOrganization;
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    activeMemberOf($organization);

    overrideOrganizationPermission($organization, $manager, $revoked, granted: false);
    leadEveryProject($manager, $organization);

    $page = $this->actingAs($manager)->get(teamDashboardUrl($organization))->assertOk()->viewData('page');

    expect($page['props']['canViewTeamScreencasts'])->toBeFalse()
        ->and($page['deferredProps'])->not->toHaveKey('recentScreencasts');
})->with([
    'without view team screencasts' => OrganizationPermission::ViewTeamScreencasts,
    'without manage team time'      => OrganizationPermission::ManageTeamTime,
]);

test('a screencast from another organization never appears, even for a shared user', function (): void {
    $lead         = teamScreencastsLead();
    $organization = $lead->currentOrganization;
    $shared       = activeMemberOf($organization);
    $other        = Organization::factory()->create();
    $other->users()->attach($shared, ['role_id' => $other->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $kept = teamCapture($organization, $shared, '2026-10-07 08:10:00');
    teamCapture($other, $shared, '2026-10-07 09:10:00');

    leadEveryProject($lead);

    expect(teamScreencastIds($lead))->toBe([$kept->id]);
});

test('a screencast person carries the uploaded icon instead of the google photo', function (): void {
    $lead         = teamScreencastsLead();
    $organization = $lead->currentOrganization;
    $person       = activeMemberOf($organization);
    giveUploadedIcon($person);

    teamCapture($organization, $person, '2026-10-07 08:10:00');

    leadEveryProject($lead);

    $item = teamDashboardSlot($lead, 'recentScreencasts')['data'][0];

    expectUploadedIcon($item['person']['avatar']);
});
