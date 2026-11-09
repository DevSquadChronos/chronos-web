<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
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
