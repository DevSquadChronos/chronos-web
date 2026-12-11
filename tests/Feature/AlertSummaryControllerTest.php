<?php

declare(strict_types = 1);

use App\Enums\AlertRecipient;
use App\Models\Alert;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

/**
 * @param array<string, mixed> $overrides
 * @return array<string, mixed>
 */
function alertSummaryPayload(array $overrides = []): array
{
    return [
        'type'             => 'hourly',
        'every_hours'      => '1',
        'thresholds'       => [50, 80, 100],
        'idle_percent'     => 20,
        'idle_after_hours' => '2',
        'project_ids'      => [],
        'audience'         => 'everyone',
        'role_ids'         => [],
        'member_ids'       => [],
        'recipients'       => ['member'],
        ...$overrides,
    ];
}

function alertSummaryUrl(Organization $organization): string
{
    return route('alerts.summary', ['organization' => $organization->slug]);
}

function memberWithRole(Organization $organization, Role $role): User
{
    $user = User::factory()->create();
    $organization->users()->attach($user, ['role_id' => $role->id]);

    return $user;
}

test('the reach counts the selected projects members in the chosen teams', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    [$project, $developer, $designer] = $organization->run(fn() => [
        Project::factory()->create(),
        Role::query()->firstWhere('name', 'Developer') ?? Role::factory()->create(['name' => 'Developer']),
        Role::query()->firstWhere('name', 'Designer') ?? Role::factory()->create(['name' => 'Designer']),
    ]);

    collect([$developer, $developer, $designer, $designer, $designer, $designer])
        ->each(fn(Role $role) => attachToProject($organization, $project, memberWithRole($organization, $role)));

    actingAs($owner)
        ->postJson(alertSummaryUrl($organization), alertSummaryPayload([
            'project_ids' => [$project->id],
            'audience'    => 'teams',
            'role_ids'    => [$developer->id],
        ]))
        ->assertOk()
        ->assertJson([
            'projectsLabel' => $project->name,
            'peopleLabel'   => 'Developer',
            'reach'         => 2,
            'reachLabel'    => '2 people',
        ]);
});

test('the summary describes the trigger and the recipients', function (array $overrides, string $triggerSummary, string $notifiesLabel): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->postJson(alertSummaryUrl($organization), alertSummaryPayload($overrides))
        ->assertOk()
        ->assertJson(['triggerSummary' => $triggerSummary, 'notifiesLabel' => $notifiesLabel]);
})->with([
    'estimate thresholds in order' => [['type' => 'estimate', 'thresholds' => [80, 50]], 'At 50 · 80% of the estimate', 'Member'],
    'estimate with no thresholds'  => [['type' => 'estimate', 'thresholds' => []], 'At –% of the estimate', 'Member'],
    'half an hour'                 => [['every_hours' => '0.5'], 'Every 0.5h added to a task', 'Member'],
    'idle time'                    => [['type' => 'idle', 'idle_percent' => 25, 'idle_after_hours' => '3'], 'Idle above 25% · after 3h tracked', 'Member'],
    'member and admins'            => [['recipients' => ['admin', 'member']], 'Every 1h added to a task', 'Member · Admins'],
    'no recipients'                => [['recipients' => []], 'Every 1h added to a task', 'No one'],
]);

test('the summary of a draft matches the list row of the same saved alert', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    [$alert, $first, $second] = $organization->run(function () {
        $first  = Project::factory()->create();
        $second = Project::factory()->create();

        $alert = Alert::factory()
            ->estimate([100, 50])
            ->forProjects($first, $second)
            ->notifying(AlertRecipient::Member, AlertRecipient::Manager)
            ->create();

        return [$alert, $first, $second];
    });

    attachToProject($organization, $first, $member);
    attachToProject($organization, $second, $owner);

    $row = [];

    actingAs($owner)
        ->get(route('alerts.index', ['organization' => $organization->slug]))
        ->assertInertia(function (Assert $page) use (&$row, $alert) {
            $row = collect($page->toArray()['props']['alerts']['data'])->firstWhere('id', $alert->id);

            return $page;
        });

    $summary = actingAs($owner)
        ->postJson(alertSummaryUrl($organization), alertSummaryPayload([
            'type'        => 'estimate',
            'thresholds'  => [100, 50],
            'project_ids' => [$first->id, $second->id],
            'recipients'  => ['member', 'manager'],
        ]))
        ->assertOk()
        ->json();

    expect($summary)->toBe(collect($row)->only([
        'triggerSummary', 'notifiesLabel', 'projectsLabel', 'peopleLabel', 'reach', 'reachLabel',
    ])->all());
});

test('another organization ids add nothing to the reach', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $other        = User::factory()->withOrganization()->create();
    $otherProject = $other->currentOrganization->run(fn() => Project::factory()->create());
    attachToProject($other->currentOrganization, $otherProject, $other);

    actingAs($owner)
        ->postJson(alertSummaryUrl($organization), alertSummaryPayload([
            'project_ids' => [$otherProject->id],
            'audience'    => 'people',
            'member_ids'  => [$other->id],
        ]))
        ->assertOk()
        ->assertJson(['projectsLabel' => 'No active projects', 'peopleLabel' => 'No one', 'reach' => 0, 'reachLabel' => '0 people']);
});

test('the summary is forbidden without the manage alerts permission', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs(activeMemberOf($organization))
        ->postJson(alertSummaryUrl($organization), alertSummaryPayload())
        ->assertForbidden();
});

test('the summary runs a constant number of queries', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $projects = $organization->run(fn() => Project::factory()->count(20)->create());

    $countFor = fn(array $projectIds) => count(capturedQueries(fn() => actingAs($owner)
        ->postJson(alertSummaryUrl($organization), alertSummaryPayload(['project_ids' => $projectIds]))
        ->assertOk()));

    $countFor([]);

    expect($countFor($projects->take(1)->pluck('id')->all()))
        ->toBe($countFor($projects->pluck('id')->all()));
});

test('the summary endpoint is rate limited', function (): void {
    $route = app('router')->getRoutes()->getByName('alerts.summary');

    expect($route->gatherMiddleware())->toContain('throttle:120,1,alerts');
});
