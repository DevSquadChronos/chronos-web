<?php

declare(strict_types = 1);

use App\Models\Activity;
use App\Models\Project;
use App\Models\Role;
use App\Models\SuspiciousActivityEvent;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

test('reports never mix two organizations', function (): void {
    ['owner' => $ownerA, 'organization' => $organizationA, 'project' => $projectA] = reportsOrganization();

    $ownerB        = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create(['name' => 'Bella Boss']);
    $organizationB = $ownerB->currentOrganization;
    $projectB      = $organizationB->run(fn() => Project::factory()->create(['name' => 'Borealis']));
    $organizationB->run(fn() => Role::factory()->create(['name' => 'Secret Role', 'slug' => 'secret-role']));
    $devB = reportsMember($organizationB, 'Bruno Dev');

    userDashboardEntry($organizationB, $devB, CarbonImmutable::parse('2026-10-21 10:00:00', 'UTC'), 600, ['project_id' => $projectB->id]);
    reportsMember($organizationA, 'Alice Dev');

    $props = reportsProps($ownerA, ['project' => [$projectB->id], 'team' => ['secret-role'], 'person' => [$devB->id]]);

    expect(reportsOfferedPeople($props))->toEqualCanonicalizing(['Olivia Owner', 'Alice Dev'])
        ->and(array_column($props['projectOptions'], 'label'))->toBe(['Apollo'])
        ->and(array_column($props['teamOptions'], 'value'))->not->toContain('secret-role')
        ->and(array_sum(array_column($props['teamOptions'], 'count')))->toBe(2)
        ->and($props['filters'])->toBe(['teams' => [], 'people' => [], 'projects' => []]);

    $organizationA->run(fn() => expect(Project::query()->whereKey($projectB->id)->exists())->toBeFalse());
});

test('a user of one organization cannot open the reports of another', function (): void {
    ['owner' => $ownerA] = reportsOrganization();

    $ownerB = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create();

    actingAs($ownerA)
        ->get(reportsUrl($ownerB->currentOrganization))
        ->assertNotFound();
});

test('estimates never include another organization jira tasks or tracked time', function (): void {
    ['owner' => $ownerA, 'organization' => $organizationA, 'project' => $projectA] = reportsOrganization();

    $ownerB        = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create();
    $organizationB = $ownerB->currentOrganization;
    $projectB      = $organizationB->run(fn() => Project::factory()->create());

    estimateTask($organizationA, $projectA, 'APO-1', 2, 3600);
    estimateTask($organizationB, $projectB, 'SEC-1', 5, 7200);

    $estimates = estimatesProps($ownerA, ['project' => [$projectB->id]]);

    expect(array_column($estimates['rows'], 'key'))->toBe(['APO-1'])
        ->and($estimates['total']['trackedSeconds'])->toBe(3600);
});

test('the estimates export never includes another organization tasks', function (): void {
    ['owner' => $ownerA, 'organization' => $organizationA, 'project' => $projectA] = reportsOrganization();

    $ownerB        = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create();
    $organizationB = $ownerB->currentOrganization;
    $projectB      = $organizationB->run(fn() => Project::factory()->create());

    estimateTask($organizationA, $projectA, 'APO-1', 2);
    estimateTask($organizationB, $projectB, 'SEC-1', 5);

    $csv = actingAs($ownerA)
        ->get(route('reports.estimates.export', ['organization' => $organizationA->slug, 'estimate_group' => 'task', 'project' => [$projectB->id]]))
        ->assertOk()
        ->streamedContent();

    expect($csv)->toContain('APO-1')->not->toContain('SEC-1');
});

test('an export link never serves a file stored for another organization', function (): void {
    Storage::fake();

    ['organization' => $organizationA] = reportsOrganization();

    $ownerB        = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create();
    $organizationB = $ownerB->currentOrganization;
    $export        = (string) Str::uuid();

    Storage::put("exports/{$organizationA->id}/estimates/{$export}.csv", 'secret');

    $url = URL::temporarySignedRoute('reports.estimates.download', now()->addDay(), [
        'organization' => $organizationB->slug,
        'export'       => $export,
        'group'        => 'task',
        'user'         => $ownerB->id,
    ]);

    actingAs($ownerB)->get($url)->assertRedirect(reportsUrl($organizationB, ['tab' => 'estimates']));
});

test('manual time never includes another organization', function (): void {
    ['owner' => $ownerA, 'organization' => $organizationA, 'project' => $projectA] = reportsOrganization();

    $ownerB        = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create(['name' => 'Bella Boss']);
    $organizationB = $ownerB->currentOrganization;
    $projectB      = $organizationB->run(fn() => Project::factory()->create(['name' => 'Borealis']));
    $devB          = reportsMember($organizationB, 'Bruno Dev');
    $devA          = reportsMember($organizationA, 'Alice Dev');

    manualTimeAdded($organizationA, $devA, $projectA, 3600);
    manualTimeAdded($organizationB, $devB, $projectB, 7200);

    $summary = reportsSlot($ownerA, 'manualTimeSummary', ['tab' => 'manual-time', 'person' => [$devB->id], 'project' => [$projectB->id]]);

    expect(array_column($summary['rows'], 'name'))->toBe(['Alice Dev'])
        ->and($summary['totals']['manualSeconds'])->toBe(3600);
});

test('the edit log never includes another organization', function (): void {
    ['owner' => $ownerA, 'organization' => $organizationA, 'project' => $projectA] = reportsOrganization();

    $ownerB        = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create(['name' => 'Bella Boss']);
    $organizationB = $ownerB->currentOrganization;
    $projectB      = $organizationB->run(fn() => Project::factory()->create(['name' => 'Borealis']));
    $devB          = reportsMember($organizationB, 'Bruno Dev');
    $devA          = reportsMember($organizationA, 'Alice Dev');

    manualTimeAdded($organizationA, $devA, $projectA, 3600);
    manualTimeAdded($organizationB, $devB, $projectB, 7200);

    $log = reportsSlot($ownerA, 'manualEditLog', ['tab' => 'manual-time', 'person' => [$devB->id]]);

    expect(array_column($log['data'], 'person'))->toBe(['Alice Dev'])
        ->and($log['total'])->toBe(1);
});

test('the manual time exports never include another organization', function (string $export): void {
    ['owner' => $ownerA, 'organization' => $organizationA, 'project' => $projectA] = reportsOrganization();

    $ownerB        = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create(['name' => 'Bella Boss']);
    $organizationB = $ownerB->currentOrganization;
    $projectB      = $organizationB->run(fn() => Project::factory()->create(['name' => 'Borealis']));
    $devB          = reportsMember($organizationB, 'Bruno Dev');

    manualTimeAdded($organizationA, reportsMember($organizationA, 'Alice Dev'), $projectA, 3600);
    manualTimeAdded($organizationB, $devB, $projectB, 7200);

    $rows = reportsCsvRows(actingAs($ownerA)->get(reportsManualTimeExportUrl($organizationA, $export, ['person' => [$devB->id]])));

    expect(implode("\n", array_map(fn(array $row) => implode(',', $row), $rows)))->not->toContain('Bruno Dev')
        ->toContain('Alice Dev');

    actingAs($ownerA)->get(reportsManualTimeExportUrl($organizationB, $export))->assertNotFound();
})->with(['summary', 'log']);

test('the overview never holds another organization\'s people, hours or activity', function (): void {
    ['owner' => $ownerA, 'organization' => $organizationA, 'project' => $projectA] = reportsOrganization();

    $ownerB        = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create(['name' => 'Bella Boss']);
    $organizationB = $ownerB->currentOrganization;
    $projectB      = $organizationB->run(fn() => Project::factory()->create(['name' => 'Borealis']));
    reportsMember($organizationB, 'Bruno Dev');

    $shared = reportsMember($organizationA, 'Sam Shared');
    $organizationB->users()->attach($shared, ['role_id' => $organizationB->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    reportsTrack($organizationA, $shared, $projectA, '2026-10-20 09:00:00', 3600);
    reportsSamples($organizationA, reportsSession($organizationA, $shared, $projectA), '2026-10-20 09:30:00', mouse: 90);
    reportsTrack($organizationB, $shared, $projectB, '2026-10-20 12:00:00', 18000, ['manually_adjusted_at' => now()]);
    reportsSamples($organizationB, reportsSession($organizationB, $shared, $projectB), '2026-10-20 12:30:00', mouse: 0, keyboard: 0, count: 30);

    $meetingSessionA = reportsSession($organizationA, $shared, $projectA);
    $meetingSessionB = reportsSession($organizationB, $shared, $projectB);

    $organizationA->run(fn() => Activity::factory()->count(3)->forSession($meetingSessionA)->state(['mouse_activity_percent' => 90, 'keyboard_activity_percent' => 0])->inMeeting()
        ->sequence(fn(Sequence $sequence) => ['captured_at' => CarbonImmutable::parse('2026-10-20 09:40:00', 'UTC')->addMinutes($sequence->index)])
        ->create());
    $organizationB->run(fn() => Activity::factory()->count(12)->forSession($meetingSessionB)->state(['mouse_activity_percent' => 90, 'keyboard_activity_percent' => 0])->inMeeting()
        ->sequence(fn(Sequence $sequence) => ['captured_at' => CarbonImmutable::parse('2026-10-20 13:00:00', 'UTC')->addMinutes($sequence->index)])
        ->create());

    $overview = reportsOverview($ownerA, ['period' => 'last-week']);
    $people   = reportsOverviewPeople($overview);

    expect(array_keys($people))->toEqualCanonicalizing(['Olivia Owner', 'Sam Shared'])
        ->and($people['Sam Shared'])->toMatchArray(['trackedSeconds' => 3600, 'idleSeconds' => 6, 'meetingSeconds' => 180, 'manualSeconds' => 0, 'activityPercent' => 90])
        ->and($overview['totals']['meetingSeconds'])->toBe(180)
        ->and(array_column($people['Sam Shared']['days'], 'seconds'))->toBe([0, 3600, 0, 0, 0, 0, 0])
        ->and($overview['totals']['trackedSeconds'])->toBe(3600);
});

test('overview exports never hold another organization\'s people or hours', function (): void {
    ['owner' => $ownerA, 'organization' => $organizationA, 'project' => $projectA] = reportsOrganization();

    $ownerB        = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create(['name' => 'Bella Boss']);
    $organizationB = $ownerB->currentOrganization;
    $projectB      = $organizationB->run(fn() => Project::factory()->create(['name' => 'Borealis']));
    reportsMember($organizationB, 'Bruno Dev');

    $shared = reportsMember($organizationA, 'Sam Shared');
    $organizationB->users()->attach($shared, ['role_id' => $organizationB->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    reportsTrack($organizationA, $shared, $projectA, '2026-10-20 09:00:00', 3600);
    reportsTrack($organizationB, $shared, $projectB, '2026-10-20 12:00:00', 18000);

    $summary = reportsCsv(actingAs($ownerA)->get(reportsExportUrl($organizationA, 'activity-summary', ['period' => 'last-week', 'sort' => 'person', 'direction' => 'asc'])));
    $heatmap = reportsCsv(actingAs($ownerA)->get(reportsExportUrl($organizationA, 'hours-by-day', ['period' => 'last-week'])));

    expect(array_column($summary, 0))->toBe(['Person', 'Olivia Owner', 'Sam Shared'])
        ->and($summary[2][1])->toBe('1h 00m')
        ->and(array_column($heatmap, 0))->toBe(['Person', 'Olivia Owner', 'Sam Shared'])
        ->and($heatmap[2][2])->toBe('1.0');
});

test('a user of one organization cannot export the overview of another', function (): void {
    ['owner' => $ownerA] = reportsOrganization();

    $ownerB = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create();

    actingAs($ownerA)
        ->get(reportsExportUrl($ownerB->currentOrganization, 'activity-summary'))
        ->assertNotFound();
});

test('hours by project never mixes two organizations', function (): void {
    ['owner' => $ownerA, 'organization' => $organizationA, 'project' => $projectA] = reportsOrganization();

    $ownerB        = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create(['name' => 'Bella Boss']);
    $organizationB = $ownerB->currentOrganization;
    $projectB      = $organizationB->run(fn() => Project::factory()->create(['name' => 'Borealis']));
    $devB          = reportsMember($organizationB, 'Bruno Dev');

    reportsTrack($organizationA, $ownerA, $projectA, seconds: 3600);
    reportsTrack($organizationB, $ownerB, $projectB, seconds: 7200);
    reportsTrack($organizationB, $devB, $projectB, '2026-10-22 10:00:00', 7200);

    $section = reportsHoursByProject($ownerA, ['project' => [$projectB->id], 'person' => [$devB->id]]);

    expect(array_column($section['projects'], 'name'))->toBe(['Apollo'])
        ->and(array_column($section['people'], 'name'))->toBe(['Olivia Owner'])
        ->and($section['totalSeconds'])->toBe(3600)
        ->and($section['peopleCount'])->toBe(1);
});

test('the hours by project export never contains another organization', function (): void {
    ['owner' => $ownerA, 'organization' => $organizationA, 'project' => $projectA] = reportsOrganization();

    $ownerB        = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create(['name' => 'Bella Boss']);
    $organizationB = $ownerB->currentOrganization;
    $projectB      = $organizationB->run(fn() => Project::factory()->create(['name' => 'Borealis']));

    reportsTrack($organizationA, $ownerA, $projectA, seconds: 3600);
    reportsTrack($organizationB, $ownerB, $projectB, seconds: 7200);

    $content = actingAs($ownerA)
        ->get(reportsHoursByProjectExportUrl($organizationA, ['project' => [$projectB->id], 'person' => [$ownerB->id]]))
        ->assertOk()
        ->streamedContent();

    expect($content)->toContain('Apollo')
        ->and($content)->not->toContain('Borealis')
        ->and($content)->not->toContain('Bella Boss');
});

test('a user of one organization cannot export the hours by project of another', function (): void {
    ['owner' => $ownerA] = reportsOrganization();

    $ownerB = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create();

    actingAs($ownerA)
        ->get(reportsHoursByProjectExportUrl($ownerB->currentOrganization))
        ->assertNotFound();
});

test('suspicious activity never counts another organization', function (): void {
    ['owner' => $ownerA, 'organization' => $organizationA] = reportsOrganization();

    $ownerB        = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create(['name' => 'Bella Boss']);
    $organizationB = $ownerB->currentOrganization;
    $devB          = reportsMember($organizationB, 'Bruno Dev');
    $devA          = reportsMember($organizationA, 'Alice Dev');
    $startedAt     = CarbonImmutable::parse('2026-10-21 09:00:00', 'UTC');

    $organizationA->run(fn() => SuspiciousActivityEvent::factory()->by($devA)->externalDevice()->at($startedAt)->create());
    $organizationB->run(fn() => SuspiciousActivityEvent::factory()->count(3)->by($devB)->suspiciousCommand()->at($startedAt)->create());

    $report = reportsSlot($ownerA, 'suspiciousActivity', ['tab' => 'suspicious-activity', 'person' => [$devB->id]]);

    expect($report['totalEvents'])->toBe(1)
        ->and(array_column($report['people'], 'name'))->toBe(['Alice Dev']);
});
