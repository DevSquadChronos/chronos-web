<?php

declare(strict_types = 1);

use App\Enums\MeetingApp;
use App\Enums\OrganizationPermission;
use App\Enums\TimeEntrySource;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\TimeEntryAdjustment;
use App\Models\TrackingSession;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

function mcpProject(Organization $organization, string $name): Project
{
    return $organization->run(fn() => Project::factory()->create(['name' => $name]));
}

function mcpTask(Organization $organization, Project $project, string $title, ?int $estimateSeconds = null): Task
{
    return $organization->run(fn() => Task::factory()->create([
        'project_id'       => $project->id,
        'title'            => $title,
        'estimate_seconds' => $estimateSeconds,
    ]));
}

function mcpAt(string $dateTime): CarbonImmutable
{
    return CarbonImmutable::parse($dateTime, 'UTC');
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 15:00:00', 'UTC'));
});

test('the owner gets everyone in the organization grouped by person, project and task', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC', 'name' => 'Olivia Owner']);
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $website      = mcpProject($organization, 'Website');
    $mobile       = mcpProject($organization, 'Mobile');
    $checkout     = mcpTask($organization, $website, 'Checkout');

    attachToProject($organization, $website, $owner);

    userDashboardEntry($organization, $owner, mcpAt('2026-10-06 09:00'), 3600, ['project_id' => $website->id, 'task_id' => $checkout->id]);
    userDashboardEntry($organization, $member, mcpAt('2026-10-07 09:00'), 1800, ['project_id' => $mobile->id]);
    userDashboardEntry($organization, $member, mcpAt('2026-09-01 09:00'), 7200, ['project_id' => $mobile->id]);

    $byPerson = mcpTool($owner, $organization, 'tracked-time-report', ['period' => '7d']);

    expect($byPerson['scope'])->toBe('organization')
        ->and($byPerson['totals']['trackedSeconds'])->toBe(5400)
        ->and(array_column($byPerson['rows'], 'trackedSeconds', 'personId'))->toBe([$owner->id => 3600, $member->id => 1800]);

    $byProject = mcpTool($owner, $organization, 'tracked-time-report', ['period' => '7d', 'group_by' => 'project']);

    expect(array_column($byProject['rows'], 'trackedSeconds', 'projectName'))->toBe(['Website' => 3600, 'Mobile' => 1800]);

    $byTask = mcpTool($owner, $organization, 'tracked-time-report', ['period' => '7d', 'group_by' => 'task', 'project_ids' => [$website->id]]);

    expect($byTask['rows'])->toHaveCount(1)
        ->and($byTask['rows'][0])->toMatchArray(['taskTitle' => 'Checkout', 'projectName' => 'Website', 'trackedSeconds' => 3600]);
});

test('a manager only sees the people on their projects', function (): void {
    $lead         = teamLead(['timezone' => 'UTC']);
    $organization = $lead->currentOrganization;
    $teammate     = activeMemberOf($organization);
    $outsider     = activeMemberOf($organization);
    $website      = mcpProject($organization, 'Website');
    $internal     = mcpProject($organization, 'Internal');

    attachToProject($organization, $website, $lead);
    attachToProject($organization, $website, $teammate);
    attachToProject($organization, $internal, $outsider);

    userDashboardEntry($organization, $teammate, mcpAt('2026-10-07 09:00'), 1800, ['project_id' => $website->id]);
    userDashboardEntry($organization, $outsider, mcpAt('2026-10-07 09:00'), 3600, ['project_id' => $internal->id]);

    $report = mcpTool($lead, $organization, 'tracked-time-report', ['period' => 'today']);

    expect($report['scope'])->toBe('projects')
        ->and(array_column($report['rows'], 'personId'))->toEqualCanonicalizing([$lead->id, $teammate->id])
        ->and($report['totals']['trackedSeconds'])->toBe(1800)
        ->and(array_column(mcpTool($lead, $organization, 'list-projects')['projects'], 'name'))->toBe(['Website'])
        ->and(array_column(mcpTool($lead, $organization, 'list-people')['people'], 'id'))->toEqualCanonicalizing([$lead->id, $teammate->id]);
});

test('a custom role with view team dashboard sees the people and projects it manages, like a manager', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;
    $role         = $organization->run(fn() => Role::factory()
        ->withPermissions(OrganizationPermission::ViewTeamDashboard)
        ->create(['name' => 'Analyst', 'slug' => 'analyst']));

    $analyst  = activeMemberOf($organization, $role->slug);
    $teammate = activeMemberOf($organization);
    $outsider = activeMemberOf($organization);
    $analyst->update(['current_organization_id' => $organization->id, 'timezone' => 'UTC']);

    $website  = mcpProject($organization, 'Website');
    $internal = mcpProject($organization, 'Internal');
    attachToProject($organization, $website, $analyst);
    attachToProject($organization, $website, $teammate);
    attachToProject($organization, $internal, $outsider);

    expect(mcpTool($analyst, $organization, 'list-people')['scope'])->toBe('projects')
        ->and(array_column(mcpTool($analyst, $organization, 'list-people')['people'], 'id'))->toEqualCanonicalizing([$analyst->id, $teammate->id])
        ->and(array_column(mcpTool($analyst, $organization, 'list-projects')['projects'], 'name'))->toBe(['Website']);
});

test('a member only sees their own time and cannot ask for someone else', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $member->update(['timezone' => 'UTC']);

    userDashboardEntry($organization, $owner, mcpAt('2026-10-07 09:00'), 3600);
    userDashboardEntry($organization, $member, mcpAt('2026-10-07 10:00'), 900);

    $report = mcpTool($member, $organization, 'tracked-time-report', ['period' => 'today']);

    expect($report['scope'])->toBe('self')
        ->and($report['totals']['trackedSeconds'])->toBe(900)
        ->and(array_column(mcpTool($member, $organization, 'list-people')['people'], 'id'))->toBe([$member->id]);

    $refused = mcpRequest($organization, mcpTokenFor($member, $organization), 'tools/call', [
        'name'      => 'tracked-time-report',
        'arguments' => ['people_ids' => [$owner->id]],
    ])->assertOk()->json('result');

    expect($refused['isError'])->toBeTrue()
        ->and($refused['content'][0]['text'])->toContain('None of the requested people exist or are visible to you.');
});

test('the daily and weekly trend buckets time by the user timezone', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'America/Sao_Paulo']);
    $organization = $owner->currentOrganization;

    userDashboardEntry($organization, $owner, CarbonImmutable::parse('2026-10-05 22:30', 'America/Sao_Paulo'), 600);
    userDashboardEntry($organization, $owner, CarbonImmutable::parse('2026-10-06 08:00', 'America/Sao_Paulo'), 1200);

    $daily = mcpTool($owner, $organization, 'tracked-time-report', ['period' => 'range', 'start' => '2026-10-05', 'end' => '2026-10-06', 'group_by' => 'day']);

    expect($daily['rows'])->toBe([
        ['periodStart' => '2026-10-05', 'periodEnd' => '2026-10-05', 'trackedSeconds' => 600],
        ['periodStart' => '2026-10-06', 'periodEnd' => '2026-10-06', 'trackedSeconds' => 1200],
    ]);

    $weekly = mcpTool($owner, $organization, 'tracked-time-report', ['period' => '30d', 'group_by' => 'week']);

    expect(array_sum(array_column($weekly['rows'], 'trackedSeconds')))->toBe(1800)
        ->and(collect($weekly['rows'])->firstWhere('periodStart', '2026-10-05')['trackedSeconds'])->toBe(1800);
});

test('a range is refused when it is too long or ends in the future', function (array $arguments, string $message): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;

    $result = mcpRequest($organization, mcpTokenFor($owner, $organization), 'tools/call', [
        'name'      => 'tracked-time-report',
        'arguments' => ['period' => 'range', ...$arguments],
    ])->assertOk()->json('result');

    expect($result['isError'])->toBeTrue()
        ->and($result['content'][0]['text'])->toContain($message);
})->with([
    'too long'  => [['start' => '2026-01-01', 'end' => '2026-10-01'], 'The range cannot span more than 45 days.'],
    'in future' => [['start' => '2026-10-01', 'end' => '2026-10-08'], 'The range cannot end in the future.'],
]);

test('tasks are compared with their estimates and the over-estimate filter keeps only overruns', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;
    $website      = mcpProject($organization, 'Website');
    $over         = mcpTask($organization, $website, 'Checkout', 3600);
    $under        = mcpTask($organization, $website, 'Footer', 7200);
    $unestimated  = mcpTask($organization, $website, 'Header');

    userDashboardEntry($organization, $owner, mcpAt('2026-09-01 09:00'), 3000, ['project_id' => $website->id, 'task_id' => $over->id]);
    userDashboardEntry($organization, $owner, mcpAt('2026-10-06 09:00'), 1800, ['project_id' => $website->id, 'task_id' => $over->id]);
    userDashboardEntry($organization, $owner, mcpAt('2026-10-06 11:00'), 3600, ['project_id' => $website->id, 'task_id' => $under->id]);
    userDashboardEntry($organization, $owner, mcpAt('2026-10-06 13:00'), 600, ['project_id' => $website->id, 'task_id' => $unestimated->id]);

    $tasks = mcpTool($owner, $organization, 'task-effort-vs-estimate', ['period' => '7d'])['tasks'];

    expect(array_column($tasks, 'taskTitle'))->toBe(['Checkout', 'Footer'])
        ->and($tasks[0])->toMatchArray(['estimateSeconds' => 3600, 'trackedSeconds' => 4800, 'remainingSeconds' => -1200, 'percentUsed' => 133, 'isOverEstimate' => true])
        ->and($tasks[1])->toMatchArray(['trackedSeconds' => 3600, 'percentUsed' => 50, 'isOverEstimate' => false])
        ->and(array_column(mcpTool($owner, $organization, 'task-effort-vs-estimate', ['period' => '7d', 'only_over_estimate' => true])['tasks'], 'taskTitle'))->toBe(['Checkout']);
});

test('manual, edited and unusually long entries are flagged for review', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;

    $manual = userDashboardEntry($organization, $owner, mcpAt('2026-10-06 09:00'), 1800, ['source' => TimeEntrySource::Manual]);
    $edited = userDashboardEntry($organization, $owner, mcpAt('2026-10-05 09:00'), 1800, ['manually_adjusted_at' => now()]);
    $long   = userDashboardEntry($organization, $owner, mcpAt('2026-10-04 06:00'), 11 * 3600);
    userDashboardEntry($organization, $owner, mcpAt('2026-10-03 09:00'), 1800);

    $review = mcpTool($owner, $organization, 'records-needing-review', ['period' => '7d']);

    expect(array_column($review['manualEntries'], 'entryId'))->toBe([$manual->id, $edited->id])
        ->and(array_column($review['longEntries'], 'entryId'))->toBe([$long->id]);
});

test('a manager whose role lost the team dashboard only sees their own time', function (): void {
    $lead         = teamLead(['timezone' => 'UTC']);
    $organization = $lead->currentOrganization;
    $teammate     = activeMemberOf($organization);
    $website      = mcpProject($organization, 'Website');

    attachToProject($organization, $website, $lead);
    attachToProject($organization, $website, $teammate);

    userDashboardEntry($organization, $lead, mcpAt('2026-10-07 09:00'), 600, ['project_id' => $website->id]);
    userDashboardEntry($organization, $teammate, mcpAt('2026-10-07 09:00'), 1800, ['project_id' => $website->id]);

    overrideOrganizationPermission($organization, $lead, OrganizationPermission::ViewTeamDashboard, granted: false);

    $report = mcpTool($lead, $organization, 'tracked-time-report', ['period' => 'today']);

    expect($report['scope'])->toBe('self')
        ->and($report['totals']['trackedSeconds'])->toBe(600)
        ->and(array_column(mcpTool($lead, $organization, 'list-people')['people'], 'id'))->toBe([$lead->id]);
});

test('a member gets their paid time off like on their own dashboard', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $website      = mcpProject($organization, 'Website');

    $member->update(['timezone' => 'UTC']);
    attachToProject($organization, $website, $member);

    userDashboardEntry($organization, $member, mcpAt('2026-10-06 09:00'), 1800, ['project_id' => $website->id]);
    userDashboardEntry($organization, $member, mcpAt('2026-10-05 09:00'), 28800, ['project_id' => null]);

    $report = mcpTool($member, $organization, 'tracked-time-report', ['period' => '7d', 'group_by' => 'project']);

    expect($report['totals']['trackedSeconds'])->toBe(30600)
        ->and(array_column($report['rows'], 'trackedSeconds', 'projectName'))->toBe(['PTO' => 28800, 'Website' => 1800]);
});

test('day buckets follow the local day across a daylight saving change', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-10 15:00:00', 'UTC'));

    $owner        = User::factory()->withOrganization()->create(['timezone' => 'America/New_York']);
    $organization = $owner->currentOrganization;

    userDashboardEntry($organization, $owner, CarbonImmutable::parse('2026-11-01 23:30', 'America/New_York'), 1800);
    userDashboardEntry($organization, $owner, CarbonImmutable::parse('2026-11-03 23:30', 'America/New_York'), 7200);

    $daily = mcpTool($owner, $organization, 'tracked-time-report', ['period' => 'range', 'start' => '2026-10-31', 'end' => '2026-11-03', 'group_by' => 'day']);

    expect(array_column($daily['rows'], 'trackedSeconds', 'periodStart'))->toBe([
        '2026-10-31' => 0,
        '2026-11-01' => 1800,
        '2026-11-02' => 0,
        '2026-11-03' => 7200,
    ]);
});

test('a week row never starts before the requested range', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;

    userDashboardEntry($organization, $owner, mcpAt('2026-10-01 09:00'), 600);

    $weekly = mcpTool($owner, $organization, 'tracked-time-report', ['period' => 'range', 'start' => '2026-09-30', 'end' => '2026-10-06', 'group_by' => 'week']);

    expect($weekly['rows'])->toBe([
        ['periodStart' => '2026-09-30', 'periodEnd' => '2026-10-04', 'trackedSeconds' => 600],
        ['periodStart' => '2026-10-05', 'periodEnd' => '2026-10-06', 'trackedSeconds' => 0],
    ]);
});

test('idle time is only measured, once, when asked for with group_by person', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;

    userDashboardEntry($organization, $owner, mcpAt('2026-10-07 09:00'), 600);

    $idleQueries = 0;
    DB::listen(function (QueryExecuted $executed) use (&$idleQueries): void {
        $idleQueries += (int) str_contains($executed->sql, 'idle_seconds');
    });

    $withoutIdle = mcpTool($owner, $organization, 'tracked-time-report', ['period' => 'today']);

    expect($idleQueries)->toBe(0)
        ->and($withoutIdle['totals'])->toBe(['trackedSeconds' => 600, 'manualSeconds' => 0, 'idleSeconds' => null, 'meetingSeconds' => null, 'peopleCount' => 1])
        ->and($withoutIdle['rows'][0]['idleSeconds'])->toBeNull()
        ->and(mcpTool($owner, $organization, 'tracked-time-report', ['period' => 'today', 'group_by' => 'project'])['totals']['idleSeconds'])->toBeNull()
        ->and($idleQueries)->toBe(0);

    $withIdle = mcpTool($owner, $organization, 'tracked-time-report', ['period' => 'today', 'include_idle' => true]);

    expect($idleQueries)->toBe(1)
        ->and($withIdle['totals']['idleSeconds'])->toBe(0)
        ->and($withIdle['rows'][0]['idleSeconds'])->toBe(0);
});

test('effort vs estimate counts the time of people who left the project or were deactivated', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;
    $gone         = activeMemberOf($organization);
    $website      = mcpProject($organization, 'Website');
    $checkout     = mcpTask($organization, $website, 'Checkout', 3600);

    userDashboardEntry($organization, $owner, mcpAt('2026-10-06 09:00'), 1000, ['project_id' => $website->id, 'task_id' => $checkout->id]);
    userDashboardEntry($organization, $gone, mcpAt('2026-09-01 09:00'), 2000, ['project_id' => $website->id, 'task_id' => $checkout->id]);
    $organization->users()->updateExistingPivot($gone->id, ['deactivated_at' => now()]);

    $tasks = mcpTool($owner, $organization, 'task-effort-vs-estimate', ['period' => '7d'])['tasks'];

    expect($tasks[0])->toMatchArray(['taskTitle' => 'Checkout', 'trackedSeconds' => 3000, 'percentUsed' => 83]);
});

test('entries under review only cover people whose time the user can manage', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;
    $admin        = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $lead         = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $teammate     = activeMemberOf($organization);
    $website      = mcpProject($organization, 'Website');

    $admin->update(['timezone' => 'UTC']);
    $lead->update(['timezone' => 'UTC']);
    attachToProject($organization, $website, $lead);
    attachToProject($organization, $website, $teammate);

    $ownerEntry    = userDashboardEntry($organization, $owner, mcpAt('2026-10-06 09:00'), 1800, ['source' => TimeEntrySource::Manual]);
    $teammateEntry = userDashboardEntry($organization, $teammate, mcpAt('2026-10-06 10:00'), 1800, ['source' => TimeEntrySource::Manual, 'project_id' => $website->id]);

    expect(array_column(mcpTool($admin, $organization, 'records-needing-review', ['period' => '7d'])['manualEntries'], 'entryId'))->toBe([$teammateEntry->id])
        ->and(array_column(mcpTool($owner, $organization, 'records-needing-review', ['period' => '7d'])['manualEntries'], 'entryId'))->toBe([$teammateEntry->id, $ownerEntry->id]);

    overrideOrganizationPermission($organization, $lead, OrganizationPermission::ManageTeamTime, granted: false);

    expect(mcpTool($lead, $organization, 'records-needing-review', ['period' => '7d'])['manualEntries'])->toBe([]);
});

test('id lists are capped and empty optional arguments are accepted', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;

    $tooMany = mcpRequest($organization, mcpTokenFor($owner, $organization), 'tools/call', [
        'name'      => 'tracked-time-report',
        'arguments' => ['project_ids' => range(1, 101)],
    ])->assertOk()->json('result');

    expect($tooMany['isError'])->toBeTrue()
        ->and($tooMany['content'][0]['text'])->toContain('must not have more than 100 items')
        ->and(mcpTool($owner, $organization, 'tracked-time-report', ['project_ids' => null, 'people_ids' => null, 'start' => null, 'end' => null])['window']['endDate'])->toBe('2026-10-07');
});

test('a range of 45 days is accepted and 46 days is refused', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;

    $daily = mcpTool($owner, $organization, 'tracked-time-report', ['period' => 'range', 'start' => '2026-08-24', 'end' => '2026-10-07', 'group_by' => 'day']);

    $refused = mcpRequest($organization, mcpTokenFor($owner, $organization), 'tools/call', [
        'name'      => 'tracked-time-report',
        'arguments' => ['period' => 'range', 'start' => '2026-08-23', 'end' => '2026-10-07'],
    ])->assertOk()->json('result');

    expect($daily['rows'])->toHaveCount(45)
        ->and($refused['isError'])->toBeTrue()
        ->and($refused['content'][0]['text'])->toContain('The range cannot span more than 45 days.');
});

test('start and end without a period are read as a custom range', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;

    userDashboardEntry($organization, $owner, mcpAt('2026-09-10 09:00'), 600);

    expect(mcpTool($owner, $organization, 'tracked-time-report', ['start' => '2026-09-01', 'end' => '2026-09-30'])['window'])
        ->toMatchArray(['startDate' => '2026-09-01', 'endDate' => '2026-09-30']);

    $mixed = fn(array $arguments) => mcpRequest($organization, mcpTokenFor($owner, $organization), 'tools/call', ['name' => 'tracked-time-report', 'arguments' => $arguments])->assertOk()->json('result');

    expect($mixed(['period' => '7d', 'start' => '2026-09-01', 'end' => '2026-09-30'])['content'][0]['text'])->toContain('start and end only apply when period is "range"')
        ->and($mixed(['end' => '2026-09-30'])['isError'])->toBeTrue();
});

test('a day that starts after a skipped midnight keeps its first hour', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-09-20 15:00:00', 'UTC'));

    $owner        = User::factory()->withOrganization()->create(['timezone' => 'America/Santiago']);
    $organization = $owner->currentOrganization;

    userDashboardEntry($organization, $owner, mcpAt('2026-09-07 03:30'), 600);

    $daily = mcpTool($owner, $organization, 'tracked-time-report', ['period' => 'range', 'start' => '2026-09-05', 'end' => '2026-09-08', 'group_by' => 'day']);

    expect(array_column($daily['rows'], 'trackedSeconds', 'periodStart'))->toBe([
        '2026-09-05' => 0,
        '2026-09-06' => 0,
        '2026-09-07' => 600,
        '2026-09-08' => 0,
    ])->and(mcpTool($owner, $organization, 'tracked-time-report', ['period' => 'range', 'start' => '2026-09-06', 'end' => '2026-09-06'])['totals']['trackedSeconds'])->toBe(0);
});

test('a running entry counts the same in every grouping', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;

    userDashboardEntry($organization, $owner, mcpAt('2026-10-07 09:00'), 1200);
    userDashboardEntry($organization, $owner, mcpAt('2026-10-07 13:00'), 600, ['ended_at' => null]);

    foreach (['person', 'project', 'task', 'day', 'week'] as $groupBy) {
        $report = mcpTool($owner, $organization, 'tracked-time-report', ['period' => 'today', 'group_by' => $groupBy]);

        expect($report['totals']['trackedSeconds'])->toBe(1200 + 7200, $groupBy)
            ->and(array_sum(array_column($report['rows'], 'trackedSeconds')))->toBe(1200 + 7200, $groupBy);
    }
});

test('a member who only sees their own time gets no task estimates, like on the web', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $website      = mcpProject($organization, 'Website');
    $checkout     = mcpTask($organization, $website, 'Checkout', 3600);

    $member->update(['timezone' => 'UTC']);
    attachToProject($organization, $website, $member);

    userDashboardEntry($organization, $member, mcpAt('2026-10-06 09:00'), 900, ['project_id' => $website->id, 'task_id' => $checkout->id]);
    userDashboardEntry($organization, $owner, mcpAt('2026-10-06 09:00'), 2700, ['project_id' => $website->id, 'task_id' => $checkout->id]);

    $refused = mcpRequest($organization, mcpTokenFor($member, $organization), 'tools/call', ['name' => 'task-effort-vs-estimate', 'arguments' => ['period' => '7d']])
        ->assertOk()
        ->json('result');

    $byTask = mcpTool($member, $organization, 'tracked-time-report', ['period' => '7d', 'group_by' => 'task']);

    expect($refused['isError'])->toBeTrue()
        ->and($refused['content'][0]['text'])->toContain('Task estimates are only available')
        ->and($byTask['rows'][0])->toMatchArray(['taskTitle' => 'Checkout', 'trackedSeconds' => 900, 'estimateSeconds' => null]);
});

test('a manager only gets estimates for tasks and time on their own projects', function (): void {
    $lead         = teamLead(['timezone' => 'UTC']);
    $organization = $lead->currentOrganization;
    $outsider     = activeMemberOf($organization);
    $website      = mcpProject($organization, 'Website');
    $secret       = mcpProject($organization, 'Secret');
    $checkout     = mcpTask($organization, $website, 'Checkout', 3600);

    attachToProject($organization, $website, $lead);

    userDashboardEntry($organization, $lead, mcpAt('2026-10-06 09:00'), 600, ['project_id' => $website->id, 'task_id' => $checkout->id]);
    userDashboardEntry($organization, $outsider, mcpAt('2026-09-01 09:00'), 1200, ['project_id' => $website->id, 'task_id' => $checkout->id]);
    userDashboardEntry($organization, $outsider, mcpAt('2026-09-02 09:00'), 5000, ['project_id' => $secret->id, 'task_id' => $checkout->id]);

    $tasks = mcpTool($lead, $organization, 'task-effort-vs-estimate', ['period' => '7d'])['tasks'];

    expect($tasks)->toHaveCount(1)
        ->and($tasks[0])->toMatchArray(['projectName' => 'Website', 'trackedSeconds' => 1800]);

    $organization->run(fn() => $checkout->update(['project_id' => $secret->id]));

    expect(mcpTool($lead, $organization, 'task-effort-vs-estimate', ['period' => '7d'])['tasks'])->toBe([]);
});

test('a manager who can manage team time reviews their teammates entries with the edit reason', function (): void {
    $lead         = teamLead(['timezone' => 'UTC']);
    $organization = $lead->currentOrganization;
    $teammate     = activeMemberOf($organization);
    $website      = mcpProject($organization, 'Website');

    attachToProject($organization, $website, $lead);
    attachToProject($organization, $website, $teammate);
    $organization->users()->updateExistingPivot($teammate->id, ['created_at' => mcpAt('2026-09-01 09:00')]);

    $entry = userDashboardEntry($organization, $teammate, mcpAt('2026-10-06 09:00'), 1800, ['project_id' => $website->id, 'manually_adjusted_at' => now()]);
    $organization->run(fn() => TimeEntryAdjustment::factory()->create(['time_entry_id' => $entry->id, 'user_id' => $lead->id, 'reason' => 'Forgot to stop the timer']));

    $review = mcpTool($lead, $organization, 'records-needing-review', ['period' => '7d']);

    expect($review['highIdle'])->toBeNull()
        ->and($review['manualEntries'])->toHaveCount(1)
        ->and($review['manualEntries'][0])->toMatchArray(['entryId' => $entry->id, 'personId' => $teammate->id, 'latestEditReason' => 'Forgot to stop the timer'])
        ->and(array_column($review['absentDays'], 'personId'))->toContain($teammate->id)
        ->and(mcpTool($lead, $organization, 'records-needing-review', ['period' => '7d', 'include_idle' => true])['highIdle'])->toBe([]);
});

test('blank start and end are treated as left out', function (array $arguments): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;

    userDashboardEntry($organization, $owner, mcpAt('2026-10-03 09:00'), 1000);
    userDashboardEntry($organization, $owner, mcpAt('2026-10-07 09:00'), 600);

    $report = mcpTool($owner, $organization, 'tracked-time-report', $arguments);

    expect($report['window'])->toMatchArray(['startDate' => '2026-10-01', 'endDate' => '2026-10-07'])
        ->and($report['totals']['trackedSeconds'])->toBe(1600);
})->with([
    'empty'       => [['start' => '', 'end' => '']],
    'whitespace'  => [['start' => ' ', 'end' => ' ']],
    'with period' => [['period' => '7d', 'start' => '', 'end' => '']],
]);

test('an owner narrowing estimates by project still gets the whole task total, running timers included', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;
    $website      = mcpProject($organization, 'Website');
    $mobile       = mcpProject($organization, 'Mobile');
    $checkout     = mcpTask($organization, $website, 'Checkout', 36000);

    attachToProject($organization, $website, $owner);

    userDashboardEntry($organization, $owner, mcpAt('2026-10-06 09:00'), 1000, ['project_id' => $website->id, 'task_id' => $checkout->id]);
    userDashboardEntry($organization, $owner, mcpAt('2026-09-01 09:00'), 2000, ['project_id' => $mobile->id, 'task_id' => $checkout->id]);
    userDashboardEntry($organization, $owner, mcpAt('2026-10-07 14:00'), 60, ['project_id' => $website->id, 'task_id' => $checkout->id, 'ended_at' => null]);

    $tasks = mcpTool($owner, $organization, 'task-effort-vs-estimate', ['period' => '7d', 'project_ids' => [$website->id]])['tasks'];

    expect($tasks[0])->toMatchArray(['taskTitle' => 'Checkout', 'trackedSeconds' => 1000 + 2000 + 3600]);
});

test('this week starts on Monday and this month on the 1st, like the dashboard', function (): void {
    $this->travelTo(mcpAt('2026-10-15 12:00'));

    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;

    userDashboardEntry($organization, $owner, mcpAt('2026-10-12 09:00'), 600);
    userDashboardEntry($organization, $owner, mcpAt('2026-10-02 09:00'), 1200);
    userDashboardEntry($organization, $owner, mcpAt('2026-09-30 09:00'), 2400);

    $week  = mcpTool($owner, $organization, 'tracked-time-report', ['period' => 'week']);
    $month = mcpTool($owner, $organization, 'tracked-time-report', ['period' => 'month']);

    expect($week['window'])->toMatchArray(['startDate' => '2026-10-12', 'endDate' => '2026-10-15'])
        ->and(array_sum(array_column($week['rows'], 'trackedSeconds')))->toBe(600)
        ->and($month['window'])->toMatchArray(['startDate' => '2026-10-01', 'endDate' => '2026-10-15'])
        ->and(array_sum(array_column($month['rows'], 'trackedSeconds')))->toBe(1800);
});

test('idle and meeting time are reported apart, like on the dashboards', function (): void {
    $this->travelTo(mcpAt('2026-10-15 18:00'));

    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;
    $website      = mcpProject($organization, 'Website');
    $checkout     = mcpTask($organization, $website, 'Checkout');

    userDashboardEntry($organization, $owner, mcpAt('2026-10-15 09:00'), 3600, ['project_id' => $website->id, 'task_id' => $checkout->id]);

    $organization->run(function () use ($owner, $checkout): void {
        $session = TrackingSession::factory()->startedBy($owner)->create(['task_id' => $checkout->id]);

        insertActivities($session, activityMinutes(mcpAt('2026-10-15 09:00'), 15));
        insertActivities($session, activityMinutes(mcpAt('2026-10-15 09:20'), 30), meetingApp: MeetingApp::Zoom);
    });

    $report = mcpTool($owner, $organization, 'tracked-time-report', ['period' => 'today', 'include_idle' => true]);

    expect($report['totals'])->toMatchArray(['trackedSeconds' => 3600, 'idleSeconds' => 900, 'meetingSeconds' => 1800])
        ->and($report['rows'][0])->toMatchArray(['idleSeconds' => 900, 'meetingSeconds' => 1800]);
});

function mcpIdleDay(Organization $organization, User $user, Task $task, string $start, int $idleMinutes, int $meetingMinutes = 0): void
{
    userDashboardEntry($organization, $user, mcpAt($start), 3600, ['project_id' => $task->project_id, 'task_id' => $task->id]);

    $organization->run(function () use ($user, $task, $start, $idleMinutes, $meetingMinutes): void {
        $session = TrackingSession::factory()->startedBy($user)->create(['task_id' => $task->id]);

        insertActivities($session, activityMinutes(mcpAt($start), $idleMinutes));
        insertActivities($session, activityMinutes(mcpAt($start), $meetingMinutes, firstMinute: $idleMinutes), meetingApp: MeetingApp::Zoom);
    });
}

test('idle and meeting time work for periods longer than 7 days', function (bool $summarized): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC', 'name' => 'Olivia Owner']);
    $organization = $owner->currentOrganization;
    $checkout     = mcpTask($organization, mcpProject($organization, 'Website'), 'Checkout');

    mcpIdleDay($organization, $owner, $checkout, '2026-08-24 09:00', 20);
    mcpIdleDay($organization, $owner, $checkout, '2026-09-08 09:00', 20, 30);
    mcpIdleDay($organization, $owner, $checkout, '2026-10-06 09:00', 20);

    if ($summarized) {
        summarizeActivityUntil($organization, '2026-10-07 00:00:00');
        $organization->run(fn() => Activity::query()->delete());
    }

    $thirtyDays = mcpTool($owner, $organization, 'tracked-time-report', ['period' => '30d', 'include_idle' => true]);
    $fullRange  = mcpTool($owner, $organization, 'tracked-time-report', ['start' => '2026-08-24', 'end' => '2026-10-07', 'include_idle' => true]);
    $review     = mcpTool($owner, $organization, 'records-needing-review', ['period' => '30d', 'include_idle' => true]);

    expect($organization->fresh()->activity_summarized_until !== null)->toBe($summarized)
        ->and($thirtyDays['window'])->toMatchArray(['startDate' => '2026-09-08', 'endDate' => '2026-10-07'])
        ->and($thirtyDays['totals'])->toMatchArray(['trackedSeconds' => 7200, 'idleSeconds' => 2400, 'meetingSeconds' => 1800])
        ->and($thirtyDays['rows'][0])->toMatchArray(['idleSeconds' => 2400, 'meetingSeconds' => 1800])
        ->and($fullRange['totals'])->toMatchArray(['trackedSeconds' => 10800, 'idleSeconds' => 3600, 'meetingSeconds' => 1800])
        ->and($review['highIdle'])->toBe([[
            'personId'       => $owner->id,
            'name'           => 'Olivia Owner',
            'idlePercent'    => 33,
            'idleSeconds'    => 2400,
            'trackedSeconds' => 7200,
        ]]);
})->with([
    'raw activity'     => false,
    'activity summary' => true,
]);

test('idle time for long periods only covers what the user can see', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $checkout     = mcpTask($organization, mcpProject($organization, 'Website'), 'Checkout');

    mcpIdleDay($organization, $owner, $checkout, '2026-09-10 09:00', 40);
    mcpIdleDay($organization, $member, $checkout, '2026-09-10 11:00', 10);
    summarizeActivityUntil($organization, '2026-10-07 00:00:00');

    $memberReport = mcpTool($member, $organization, 'tracked-time-report', ['period' => '30d', 'include_idle' => true]);
    $ownerReport  = mcpTool($owner, $organization, 'tracked-time-report', ['period' => '30d', 'include_idle' => true]);

    expect(array_column($memberReport['rows'], 'personId'))->toBe([$member->id])
        ->and($memberReport['totals'])->toMatchArray(['trackedSeconds' => 3600, 'idleSeconds' => 600])
        ->and(mcpTool($member, $organization, 'records-needing-review', ['period' => '30d', 'include_idle' => true])['highIdle'])->toBe([])
        ->and($ownerReport['totals'])->toMatchArray(['trackedSeconds' => 7200, 'idleSeconds' => 3000]);
});

test('include_idle still needs a range of at most 45 days', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;

    $result = mcpRequest($organization, mcpTokenFor($owner, $organization), 'tools/call', ['name' => 'tracked-time-report', 'arguments' => ['start' => '2026-08-23', 'end' => '2026-10-07', 'include_idle' => true]])
        ->assertOk()
        ->json('result');

    expect($result['isError'])->toBeTrue()
        ->and($result['content'][0]['text'])->toContain('The range cannot span more than 45 days.');
});

test('paid time off is not listed as a manual entry to review', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;

    $manual = userDashboardEntry($organization, $owner, mcpAt('2026-10-06 09:00'), 1800, ['source' => TimeEntrySource::Manual]);
    userDashboardEntry($organization, $owner, mcpAt('2026-10-05 09:00'), 8 * 3600, ['source' => TimeEntrySource::Pto, 'project_id' => null, 'manually_adjusted_at' => now()]);

    expect(array_column(mcpTool($owner, $organization, 'records-needing-review', ['period' => '7d'])['manualEntries'], 'entryId'))->toBe([$manual->id]);
});

test('a blank group_by is read as person', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;

    expect(mcpTool($owner, $organization, 'tracked-time-report', ['period' => '7d', 'group_by' => ''])['groupBy'])->toBe('person');
});

test('the internal calendar project is not listed', function (): void {
    $owner        = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $owner->currentOrganization;

    mcpProject($organization, 'Website');
    $organization->run(fn() => Project::factory()->create(['name' => 'Google Calendar', 'is_calendar' => true]));

    expect(array_column(mcpTool($owner, $organization, 'list-projects')['projects'], 'name'))->toBe(['Website']);
});

test('a report on projects that do not exist says so', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $result = mcpRequest($organization, mcpTokenFor($owner, $organization), 'tools/call', ['name' => 'tracked-time-report', 'arguments' => ['project_ids' => [999999]]])
        ->assertOk()
        ->json('result');

    expect($result['isError'])->toBeTrue()
        ->and($result['content'][0]['text'])->toContain('None of the requested projects exist or are visible to you.');
});
