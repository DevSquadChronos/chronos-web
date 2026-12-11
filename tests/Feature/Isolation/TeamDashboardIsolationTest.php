<?php

declare(strict_types = 1);

use App\Models\Activity;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Screenshot;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\TrackingSessionPeriod;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;

use function Pest\Laravel\actingAs;

/** @return array{project: Project, person: User, screenshotId: int} */
function seedTeamDashboardOrganization(Organization $organization, User $shared, string $name, int $seconds, int $idleSamples): array
{
    $person = User::factory()->create(['name' => "{$name} person"]);
    $organization->users()->attach($person, [
        'role_id'    => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER),
        'created_at' => CarbonImmutable::parse('2026-09-01 12:00:00', 'UTC'),
    ]);

    [$project, $task] = $organization->run(function () use ($name) {
        $project = Project::factory()->create(['name' => "{$name} project"]);

        return [$project, Task::factory()->create(['project_id' => $project->id, 'title' => "{$name} task"])];
    });

    $startedAt = CarbonImmutable::parse('2026-10-07 08:00:00', 'UTC');

    foreach ([$person, $shared] as $member) {
        userDashboardEntry($organization, $member, $startedAt, $seconds, ['project_id' => $project->id, 'task_id' => $task->id]);
    }

    $screenshotId = $organization->run(function () use ($person, $shared, $startedAt, $idleSamples, $task) {
        $sessions = [];

        foreach ([$person, $shared] as $member) {
            $sessions[$member->id] = TrackingSession::factory()->startedBy($member)->syncedAt(now())->create(['task_id' => $task->id]);

            foreach (range(1, $idleSamples) as $minute) {
                Activity::factory()->forSession($sessions[$member->id])->idle()->at($startedAt->addMinutes($minute))->create();
                Activity::factory()->forSession($sessions[$member->id])->idle()->inMeeting()->at($startedAt->addMinutes(4 + $minute))->create();
            }
        }

        return Screenshot::factory()->create([
            'time_entry_id'              => TimeEntry::query()->where('user_id', $person->id)->value('id'),
            'tracking_session_period_id' => TrackingSessionPeriod::factory()->create(['tracking_session_id' => $sessions[$person->id]->id])->id,
            'captured_at'                => $startedAt->addMinutes(5),
        ])->id;
    });

    return ['project' => $project, 'person' => $person, 'screenshotId' => $screenshotId];
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-08 15:00:00', 'UTC'));
});

test('every section of one organization team dashboard shows none of another organization data', function (): void {
    $lead   = teamLead(['name' => 'Olivia Lead', 'timezone' => 'UTC']);
    $a      = $lead->currentOrganization;
    $b      = User::factory()->withOrganization()->create(['name' => 'Bravo owner'])->currentOrganization;
    $shared = activeMemberOf($a);
    $shared->update(['name' => 'Sam Shared']);
    $b->users()->attach($shared, ['role_id' => $b->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $a->users()->updateExistingPivot($shared->id, ['created_at' => CarbonImmutable::parse('2026-09-01 12:00:00', 'UTC')]);
    $a->users()->updateExistingPivot($lead->id, ['created_at' => CarbonImmutable::parse('2026-09-01 12:00:00', 'UTC')]);

    $own   = seedTeamDashboardOrganization($a, $shared, 'Alpha', 600, 1);
    $other = seedTeamDashboardOrganization($b, $shared, 'Bravo', 1800, 2);

    foreach ([$lead, $own['person'], $shared] as $teammate) {
        attachToProject($a, $own['project'], $teammate);
    }

    $query = ['period' => 'yesterday'];

    $props = actingAs($lead)->get(teamDashboardUrl($a, $query))->assertOk()->viewData('page')['props'];

    expect(array_column($props['projectOptions'], 'label'))->toBe(['Alpha project'])
        ->and(array_column($props['personOptions']['active'], 'label'))->toBe(['Alpha person', 'Olivia Lead', 'Sam Shared'])
        ->and(teamDashboardSlot($lead, 'summary', $query, $a))->toBe([
            'trackedSeconds'  => 1200,
            'manualSeconds'   => 0,
            'idleSeconds'     => 120,
            'meetingSeconds'  => 120,
            'peopleCount'     => 3,
            'workingNowCount' => 2,
        ])
        ->and(collect(teamDashboardSlot($lead, 'comparePeople', $query, $a)['rows'])->pluck('trackedSeconds', 'name')->all())->toBe(['Alpha person' => 600, 'Olivia Lead' => 0, 'Sam Shared' => 600])
        ->and(teamDashboardSlot($lead, 'unusualActivity', $query, $a)['alerts'])->toBe([['type' => 'absent', 'days' => 1, 'names' => ['Olivia Lead']]])
        ->and(array_column(teamDashboardSlot($lead, 'recentScreencasts', $query, $a)['data'], 'id'))->toBe([$own['screenshotId']])->not->toContain($other['screenshotId'])
        ->and(array_column(teamDashboardSlot($lead, 'topProjects', $query, $a)['slices'], 'label'))->toBe(['Alpha project'])
        ->and(array_column(teamDashboardSlot($lead, 'topTasks', $query, $a)['tasks'], 'title'))->toBe(['Alpha task']);

    $content = actingAs($lead)->get(teamDashboardExportUrl($a, $query))->assertOk()->streamedContent();

    expect($content)->toContain('Alpha project')
        ->and($content)->not->toContain('Bravo');
});

test('another organization project and people passed as filters are dropped', function (): void {
    $lead = teamLead(['timezone' => 'UTC']);
    $a    = $lead->currentOrganization;
    $b    = User::factory()->withOrganization()->create()->currentOrganization;

    $other = seedTeamDashboardOrganization($b, User::factory()->create(), 'Bravo', 1800, 2);

    actingAs($lead)
        ->get(teamDashboardUrl($a, ['project' => [$other['project']->id], 'people' => [$other['person']->id]]))
        ->assertOk()
        ->assertInertia(fn($page) => $page
            ->where('filters.projects', [])
            ->where('filters.people', []));

    expect(teamDashboardSlot($lead, 'summary', ['people' => [$other['person']->id]], $a))->toMatchArray(['trackedSeconds' => 0, 'peopleCount' => 1]);

    $content = actingAs($lead)->get(teamDashboardExportUrl($a, ['people' => [$other['person']->id]]))->assertOk()->streamedContent();

    expect($content)->not->toContain('Bravo');
});
