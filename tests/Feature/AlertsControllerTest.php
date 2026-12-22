<?php

declare(strict_types = 1);

use App\Enums\AlertRecipient;
use App\Enums\OrganizationPermission;
use App\Models\Alert;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Support\AlertQaMode;
use App\Support\AlertTriggerOptions;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

/** @return array{0: User, 1: Organization} */
function alertsOwner(): array
{
    $owner = User::factory()->withOrganization()->create();

    return [$owner, $owner->currentOrganization];
}

/** @return array<string, mixed> */
function alertRow(User $viewer, Organization $organization, Alert $alert): array
{
    $rows = [];

    actingAs($viewer)
        ->get(alertsUrl($organization))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$rows) {
            $rows = $page->toArray()['props']['alerts']['data'];

            return $page;
        });

    return collect($rows)->firstWhere('id', $alert->id);
}

test('an owner sees every alert with the active and paused counts', function (): void {
    [$owner, $organization] = alertsOwner();

    $organization->run(function (): void {
        Alert::factory()->count(3)->create();
        Alert::factory()->paused()->create();
    });

    actingAs($owner)
        ->get(alertsUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('alerts')
            ->has('alerts.data', 4)
            ->where('counts', ['all' => 4, 'active' => 3, 'paused' => 1])
            ->where('filters', ['status' => 'all', 'type' => null, 'search' => null]));
});

test('alerts are listed newest first', function (): void {
    [$owner, $organization] = alertsOwner();

    $organization->run(function (): void {
        Alert::factory()->create(['name' => 'Oldest', 'created_at' => now()->subDays(2)]);
        Alert::factory()->create(['name' => 'Newest', 'created_at' => now()]);
        Alert::factory()->create(['name' => 'Middle', 'created_at' => now()->subDay()]);
    });

    actingAs($owner)
        ->get(alertsUrl($organization))
        ->assertInertia(fn(Assert $page) => $page
            ->where('alerts.data.0.name', 'Newest')
            ->where('alerts.data.1.name', 'Middle')
            ->where('alerts.data.2.name', 'Oldest'));
});

test('the list shows fifteen alerts per page', function (): void {
    [$owner, $organization] = alertsOwner();

    $organization->run(fn() => Alert::factory()->count(20)->create());

    actingAs($owner)
        ->get(alertsUrl($organization))
        ->assertInertia(fn(Assert $page) => $page
            ->has('alerts.data', 15)
            ->where('alerts.current_page', 1)
            ->where('alerts.last_page', 2)
            ->where('alerts.total', 20)
            ->where('counts.all', 20));

    actingAs($owner)
        ->get(alertsUrl($organization, ['page' => 2]))
        ->assertInertia(fn(Assert $page) => $page
            ->has('alerts.data', 5)
            ->where('alerts.current_page', 2));
});

test('a page past the last page shows the last page', function (): void {
    [$owner, $organization] = alertsOwner();

    $organization->run(fn() => Alert::factory()->count(16)->create());

    actingAs($owner)
        ->get(alertsUrl($organization, ['page' => 9]))
        ->assertInertia(fn(Assert $page) => $page
            ->has('alerts.data', 1)
            ->where('alerts.current_page', 2));
});

test('the page links keep the active filters', function (): void {
    [$owner, $organization] = alertsOwner();

    $organization->run(function (): void {
        Alert::factory()->paused()->count(16)->create();
        Alert::factory()->create();
    });

    actingAs($owner)
        ->get(alertsUrl($organization, ['status' => 'paused']))
        ->assertInertia(fn(Assert $page) => $page
            ->where('alerts.total', 16)
            ->where('alerts.links.2.url', fn(string $url) => str_contains($url, 'status=paused') && str_contains($url, 'page=2')));
});

test('a member without the manage alerts permission is forbidden', function (): void {
    [, $organization] = alertsOwner();

    actingAs(activeMemberOf($organization))
        ->get(alertsUrl($organization))
        ->assertForbidden();
});

test('a custom role holding the manage alerts permission can open the alerts page', function (): void {
    [, $organization] = alertsOwner();

    $role = $organization->run(fn() => Role::factory()->withPermissions(OrganizationPermission::ManageAlerts)->create());
    $user = User::factory()->create();
    $organization->users()->attach($user, ['role_id' => $role->id]);

    actingAs($user)
        ->get(alertsUrl($organization))
        ->assertOk();
});

test('each row carries the type label, trigger summary and notifies label', function (Closure $factory, string $typeLabel, string $summary): void {
    [$owner, $organization] = alertsOwner();

    $alert = $organization->run(fn() => $factory()->create());

    expect(alertRow($owner, $organization, $alert))
        ->toMatchArray([
            'typeLabel'      => $typeLabel,
            'triggerSummary' => $summary,
            'active'         => true,
        ]);
})->with([
    'every hour'           => [fn() => Alert::factory()->hourly(1), 'Hours on a task', 'Every 1h added to a task'],
    'every half hour'      => [fn() => Alert::factory()->hourly(0.5), 'Hours on a task', 'Every 0.5h added to a task'],
    'unsorted thresholds'  => [fn() => Alert::factory()->estimate([100, 50, 80]), 'Task estimate', 'At 50 · 80 · 100% of the estimate'],
    'idle after two hours' => [fn() => Alert::factory()->idle(20, 2), 'Idle time', 'Idle above 20% · after 2h tracked'],
]);

test('notifies lists the recipients in a fixed order', function (array $recipients, string $label): void {
    [$owner, $organization] = alertsOwner();

    $alert = $organization->run(fn() => Alert::factory()->notifying(...$recipients)->create());

    expect(alertRow($owner, $organization, $alert)['notifiesLabel'])->toBe($label);
})->with([
    'member and manager' => [[AlertRecipient::Manager, AlertRecipient::Member], 'Member · Manager'],
    'everyone'           => [[AlertRecipient::Admin, AlertRecipient::Member, AlertRecipient::Manager], 'Member · Manager · Admins'],
    'no one'             => [[], 'No one'],
]);

test('a paused alert reports itself as inactive', function (): void {
    [$owner, $organization] = alertsOwner();

    $alert = $organization->run(fn() => Alert::factory()->paused()->create());

    expect(alertRow($owner, $organization, $alert)['active'])->toBeFalse();
});

test('applies to names the scope of projects', function (): void {
    [$owner, $organization] = alertsOwner();

    [$all, $single, $several] = $organization->run(function () {
        $chronos   = Project::factory()->create(['name' => 'Chronos Redesign']);
        $marketing = Project::factory()->create(['name' => 'Marketing Site']);

        return [
            Alert::factory()->create(),
            Alert::factory()->forProjects($chronos)->create(),
            Alert::factory()->forProjects($chronos, $marketing)->create(),
        ];
    });

    expect(alertRow($owner, $organization, $all)['projectsLabel'])->toBe('All active projects')
        ->and(alertRow($owner, $organization, $single)['projectsLabel'])->toBe('Chronos Redesign')
        ->and(alertRow($owner, $organization, $several)['projectsLabel'])->toBe('2 projects');
});

test('archived projects drop out of the scope and the reach', function (): void {
    [$owner, $organization] = alertsOwner();
    $member                 = activeMemberOf($organization);

    [$partly, $fully] = $organization->run(function () use ($organization, $member) {
        $active   = Project::factory()->create(['name' => 'Still active']);
        $archived = Project::factory()->archived()->create();
        attachToProject($organization, $archived, $member);

        return [
            Alert::factory()->forProjects($active, $archived)->create(),
            Alert::factory()->forProjects($archived)->create(),
        ];
    });

    expect(alertRow($owner, $organization, $partly))->toMatchArray(['projectsLabel' => 'Still active', 'reach' => 0])
        ->and(alertRow($owner, $organization, $fully))->toMatchArray([
            'projectsLabel' => 'No active projects',
            'reach'         => 0,
            'reachLabel'    => '0 people',
        ]);
});

test('reach counts each active member of the scoped projects once', function (): void {
    [$owner, $organization] = alertsOwner();
    $both                   = activeMemberOf($organization);
    $onlyFirst              = activeMemberOf($organization);
    $deactivated            = activeMemberOf($organization);
    $outsider               = activeMemberOf($organization);
    $organization->users()->updateExistingPivot($deactivated->id, ['deactivated_at' => now()]);

    $alert = $organization->run(function () use ($organization, $both, $onlyFirst, $deactivated, $outsider) {
        $first  = Project::factory()->create();
        $second = Project::factory()->create();
        $other  = Project::factory()->create();

        attachToProject($organization, $first, $both);
        attachToProject($organization, $second, $both);
        attachToProject($organization, $first, $onlyFirst);
        attachToProject($organization, $first, $deactivated);
        attachToProject($organization, $other, $outsider);

        return Alert::factory()->forProjects($first, $second)->create();
    });

    expect(alertRow($owner, $organization, $alert))->toMatchArray([
        'peopleLabel' => 'Everyone',
        'reach'       => 2,
        'reachLabel'  => '2 people',
    ]);
});

test('teams filter the reach by role and show the current role names', function (): void {
    [$owner, $organization] = alertsOwner();
    activeMemberOf($organization);
    activeMemberOf($organization);

    $alert = $organization->run(function () use ($organization) {
        $project = Project::factory()->create();

        foreach ($organization->users as $user) {
            attachToProject($organization, $project, $user);
        }

        $role = Role::query()->where('slug', 'member')->firstOrFail();
        $role->update(['name' => 'Engineer']);

        $manager = Role::query()->where('slug', 'manager')->firstOrFail();

        return Alert::factory()->forTeams($role, $manager)->create();
    });

    expect(alertRow($owner, $organization, $alert))->toMatchArray([
        'peopleLabel' => 'Engineer, Product Manager',
        'reach'       => 2,
        'reachLabel'  => '2 people',
    ]);
});

test('a team whose role was deleted drops out of the label and the reach', function (): void {
    [$owner, $organization] = alertsOwner();

    $alert = $organization->run(function () {
        $role  = Role::factory()->create(['name' => 'Contractors']);
        $alert = Alert::factory()->forTeams($role)->create();
        $role->delete();

        return $alert;
    });

    expect(alertRow($owner, $organization, $alert))->toMatchArray([
        'peopleLabel' => 'No teams',
        'reach'       => 0,
    ]);
});

test('people filter the reach to the chosen members', function (): void {
    [$owner, $organization] = alertsOwner();
    $chosen                 = activeMemberOf($organization);
    $other                  = activeMemberOf($organization);

    [$one, $two] = $organization->run(function () use ($organization, $owner, $chosen, $other) {
        $project = Project::factory()->create();
        attachToProject($organization, $project, $chosen);
        attachToProject($organization, $project, $other);

        return [
            Alert::factory()->forPeople($chosen)->create(),
            Alert::factory()->forPeople($chosen, $owner)->create(),
        ];
    });

    expect(alertRow($owner, $organization, $one))->toMatchArray([
        'peopleLabel' => '1 person',
        'reach'       => 1,
        'reachLabel'  => '1 person',
    ])->and(alertRow($owner, $organization, $two))->toMatchArray([
        'peopleLabel' => '2 people',
        'reach'       => 1,
    ]);
});

test('the listing runs the same number of queries for one alert or twenty', function (): void {
    [$owner, $organization] = alertsOwner();

    $organization->run(fn() => Alert::factory()->create());

    $one = count(capturedQueries(fn() => actingAs($owner->fresh())->get(alertsUrl($organization))->assertOk()));

    $organization->run(function (): void {
        $project = Project::factory()->create();
        $role    = Role::factory()->create();

        Alert::factory()->count(7)->forProjects($project)->create();
        Alert::factory()->count(6)->forTeams($role)->create();
        Alert::factory()->count(6)->forPeople(User::factory()->create())->create();
    });

    $twenty = count(capturedQueries(fn() => actingAs($owner->fresh())->get(alertsUrl($organization))->assertOk()));

    expect($twenty)->toBe($one);
});

test('status, type and search combine to narrow the list', function (): void {
    [$owner, $organization] = alertsOwner();

    $organization->run(function (): void {
        Alert::factory()->estimate()->create(['name' => 'Estimate warning']);
        Alert::factory()->estimate()->paused()->create(['name' => 'Paused estimate warning']);
        Alert::factory()->estimate()->create(['name' => 'Budget guard', 'message' => 'You are over budget on {task}.']);
        Alert::factory()->hourly()->create(['name' => 'Hourly estimate nudge']);
    });

    actingAs($owner)
        ->get(alertsUrl($organization, ['status' => 'active', 'type' => 'estimate', 'search' => 'estimate']))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('alerts.data', 1)
            ->where('alerts.data.0.name', 'Estimate warning')
            ->where('filters', ['status' => 'active', 'type' => 'estimate', 'search' => 'estimate'])
            ->where('counts', ['all' => 4, 'active' => 3, 'paused' => 1]));
});

test('the paused tab only lists paused alerts', function (): void {
    [$owner, $organization] = alertsOwner();

    $organization->run(function (): void {
        Alert::factory()->create(['name' => 'Running']);
        Alert::factory()->paused()->create(['name' => 'On hold']);
    });

    actingAs($owner)
        ->get(alertsUrl($organization, ['status' => 'paused']))
        ->assertInertia(fn(Assert $page) => $page->has('alerts.data', 1)->where('alerts.data.0.name', 'On hold'));
});

test('the search matches the message and ignores case', function (): void {
    [$owner, $organization] = alertsOwner();

    $organization->run(function (): void {
        Alert::factory()->idle()->create(['name' => 'Away check', 'message' => 'Your idle time today is {idle}.']);
        Alert::factory()->hourly()->create(['name' => 'Hourly check-in', 'message' => 'You have added {hours} to {task}.']);
    });

    actingAs($owner)
        ->get(alertsUrl($organization, ['search' => 'IDLE']))
        ->assertInertia(fn(Assert $page) => $page->has('alerts.data', 1)->where('alerts.data.0.name', 'Away check'));
});

test('unknown status and type values fall back to the defaults', function (): void {
    [$owner, $organization] = alertsOwner();

    $organization->run(fn() => Alert::factory()->count(2)->create());

    actingAs($owner)
        ->get(alertsUrl($organization, ['status' => 'archived', 'type' => 'weekly']))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('alerts.data', 2)
            ->where('filters', ['status' => 'all', 'type' => null, 'search' => null]));
});

test('a search longer than one hundred characters is rejected', function (): void {
    [$owner, $organization] = alertsOwner();

    actingAs($owner)
        ->get(alertsUrl($organization, ['search' => str_repeat('a', 101)]))
        ->assertSessionHasErrors('search');
});

test('an organization with no alerts gets an empty list and zero counts', function (): void {
    [$owner, $organization] = alertsOwner();

    actingAs($owner)
        ->get(alertsUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('alerts')
            ->has('alerts.data', 0)
            ->where('counts', ['all' => 0, 'active' => 0, 'paused' => 0]));
});

test('the alerts list has no open alert sheet', function (): void {
    [$owner, $organization] = alertsOwner();

    actingAs($owner)
        ->get(alertsUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('alerts')
            ->where('editor', null)
            ->missing('formOptions'));
});

test('new alert opens the alert sheet over the list with the defaults', function (): void {
    [$owner, $organization] = alertsOwner();

    $organization->run(fn() => Alert::factory()->create());

    actingAs($owner)
        ->get(route('alerts.create', ['organization' => $organization->slug, 'status' => 'paused']))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('alerts')
            ->has('alerts.data', 0)
            ->where('counts.all', 1)
            ->where('filters.status', 'paused')
            ->where('editor.mode', 'create')
            ->where('editor.alert', [
                'id'                   => null,
                'name'                 => '',
                'type'                 => 'hourly',
                'every_hours'          => '1',
                'thresholds'           => [50, 80, 100],
                'idle_percent'         => 20,
                'idle_after_hours'     => '2',
                'project_ids'          => [],
                'audience'             => 'everyone',
                'role_ids'             => [],
                'member_ids'           => [],
                'recipients'           => ['member'],
                'message'              => 'You have added {hours} to {task}. Check the description is still accurate.',
                'name_translations'    => ['pt' => '', 'es' => ''],
                'message_translations' => ['pt' => '', 'es' => ''],
            ])
            ->where('editor.summary.triggerSummary', 'Every 1h added to a task')
            ->where('editor.summary.projectsLabel', 'All active projects')
            ->where('editor.summary.peopleLabel', 'Everyone')
            ->where('editor.summary.notifiesLabel', 'Member')
            ->has('formOptions'));
});

test('opening the alert sheet from the list reloads only the sheet props', function (): void {
    [$owner, $organization] = alertsOwner();

    $organization->run(fn() => Alert::factory()->create());

    actingAs($owner)
        ->get(route('alerts.create', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->reloadOnly(['editor', 'formOptions'], fn(Assert $reload) => $reload
                ->where('editor.mode', 'create')
                ->has('formOptions')
                ->missing('alerts')
                ->missing('counts')
                ->missing('filters')));
});

test('edit alert opens the alert sheet with the stored values', function (): void {
    [$owner, $organization] = alertsOwner();

    $alert = $organization->run(fn() => Alert::factory()
        ->estimate([100, 50])
        ->paused()
        ->notifying(AlertRecipient::Member, AlertRecipient::Manager)
        ->create(['name' => 'Estimate warning', 'message' => 'Watch {task}.']));

    actingAs($owner)
        ->get(route('alerts.edit', ['organization' => $organization->slug, 'alert' => $alert->id]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('alerts')
            ->has('alerts.data', 1)
            ->where('editor.mode', 'edit')
            ->where('editor.alert', [
                'id'                   => $alert->id,
                'name'                 => 'Estimate warning',
                'type'                 => 'estimate',
                'every_hours'          => '1',
                'thresholds'           => [100, 50],
                'idle_percent'         => 20,
                'idle_after_hours'     => '2',
                'project_ids'          => [],
                'audience'             => 'everyone',
                'role_ids'             => [],
                'member_ids'           => [],
                'recipients'           => ['member', 'manager'],
                'message'              => 'Watch {task}.',
                'name_translations'    => ['pt' => '', 'es' => ''],
                'message_translations' => ['pt' => '', 'es' => ''],
            ])
            ->where('editor.summary.triggerSummary', 'At 50 · 100% of the estimate')
            ->where('editor.summary.notifiesLabel', 'Member · Manager'));
});

test('the alert sheet summary of an alert matches its list row', function (): void {
    [$owner, $organization] = alertsOwner();

    $alert = $organization->run(fn() => Alert::factory()->idle(25, 3)->notifying(AlertRecipient::Admin)->create());
    $row   = alertRow($owner, $organization, $alert);

    actingAs($owner)
        ->get(route('alerts.edit', ['organization' => $organization->slug, 'alert' => $alert->id]))
        ->assertInertia(fn(Assert $page) => $page->where('editor.summary', collect($row)->only([
            'triggerSummary', 'notifiesLabel', 'projectsLabel', 'peopleLabel', 'reach', 'reachLabel',
        ])->all()));
});

test('the alert sheet offers active projects, active members and the organization roles', function (): void {
    [$owner, $organization] = alertsOwner();
    $member                 = activeMemberOf($organization);
    $deactivated            = activeMemberOf($organization);
    $organization->users()->updateExistingPivot($deactivated->id, ['deactivated_at' => now()]);

    [$active, $archived, $role] = $organization->run(fn() => [
        Project::factory()->create(['name' => 'Chronos Redesign']),
        Project::factory()->archived()->create(),
        Role::factory()->create(['name' => 'QA']),
        Project::factory()->create(['name' => Project::CALENDAR_NAME, 'is_calendar' => true]),
    ]);

    [, $otherOrganization] = alertsOwner();
    $otherOrganization->run(fn() => [Project::factory()->create(), Role::factory()->create(['name' => 'Elsewhere'])]);

    actingAs($owner)
        ->get(route('alerts.create', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(function (Assert $page) use ($owner, $member, $deactivated, $active, $archived, $role) {
            $options = $page->toArray()['props']['formOptions'];

            expect($options['projects'])->toBe([['value' => (string) $active->id, 'label' => 'Chronos Redesign']])
                ->and(collect($options['projects'])->pluck('value'))->not->toContain((string) $archived->id)
                ->and(collect($options['members'])->pluck('value')->all())->toEqualCanonicalizing([(string) $owner->id, (string) $member->id])
                ->and(collect($options['members'])->pluck('value'))->not->toContain((string) $deactivated->id)
                ->and($options['members'][0])->toHaveKeys(['value', 'label'])->not->toHaveKey('avatar')
                ->and(collect($options['roles'])->pluck('value'))->toContain((string) $role->id)
                ->and(collect($options['roles'])->pluck('label'))->not->toContain('Elsewhere')
                ->and($options['triggers'])->toBe([
                    'everyHours'     => AlertQaMode::everyHours(),
                    'thresholds'     => AlertQaMode::thresholds(),
                    'idlePercents'   => AlertQaMode::idlePercents(),
                    'idleAfterHours' => AlertQaMode::idleAfterHours(),
                    'qa'             => [
                        'everyHours'     => AlertTriggerOptions::EVERY_HOURS_QA,
                        'thresholds'     => AlertTriggerOptions::THRESHOLDS_QA,
                        'idlePercents'   => AlertTriggerOptions::IDLE_PERCENTS_QA,
                        'idleAfterHours' => AlertTriggerOptions::IDLE_AFTER_HOURS_QA,
                    ],
                ])
                ->and($options['types'][1])->toBe([
                    'value'           => 'estimate',
                    'label'           => 'Task estimate',
                    'description'     => 'When tracked time reaches a share of the task estimate.',
                    'defaultMessage'  => 'You have used {percent} of the {estimate} estimate for {task}.',
                    'defaultMessages' => [
                        'pt' => 'Você usou {percent} da estimativa de {estimate} para {task}.',
                        'es' => 'Has usado el {percent} de la estimación de {estimate} para {task}.',
                    ],
                    'variables' => ['{member}', '{task}', '{project}', '{percent}', '{estimate}', '{tracked}'],
                ])
                ->and($options['recipients'])->toBe([
                    ['value' => 'member', 'label' => 'The person tracking', 'description' => 'Gets the notification on their desktop.'],
                    ['value' => 'manager', 'label' => 'Project manager', 'description' => 'Gets a copy for the people on their projects.'],
                    ['value' => 'admin', 'label' => 'Admins', 'description' => 'Everyone with the Admin role gets a copy.'],
                ]);

            return $page;
        });
});

test('the alert sheet is forbidden without the manage alerts permission', function (): void {
    [, $organization] = alertsOwner();
    $member           = activeMemberOf($organization);

    $alert = $organization->run(fn() => Alert::factory()->create());

    actingAs($member)
        ->get(route('alerts.create', ['organization' => $organization->slug]))
        ->assertForbidden();

    actingAs($member)
        ->get(route('alerts.edit', ['organization' => $organization->slug, 'alert' => $alert->id]))
        ->assertForbidden();
});

test('editing another organization alert is not found', function (): void {
    [$owner, $organization] = alertsOwner();
    [, $otherOrganization]  = alertsOwner();

    $foreignAlert = $otherOrganization->run(fn() => Alert::factory()->create());

    actingAs($owner)
        ->get(route('alerts.edit', ['organization' => $organization->slug, 'alert' => $foreignAlert->id]))
        ->assertNotFound();
});

test('editing an alert that does not exist is not found', function (): void {
    [$owner, $organization] = alertsOwner();

    actingAs($owner)
        ->get(route('alerts.edit', ['organization' => $organization->slug, 'alert' => 999999]))
        ->assertNotFound();
});

/**
 * @param array<string, mixed> $overrides
 * @return array<string, mixed>
 */
function alertPayload(array $overrides = []): array
{
    return [
        'name'             => 'Hourly check-in',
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
        'message'          => 'You have added {hours} to {task}. Check the description is still accurate.',
        ...$overrides,
    ];
}

function storeAlertUrl(Organization $organization): string
{
    return route('alerts.store', ['organization' => $organization->slug]);
}

test('creating an alert saves only the chosen type trigger and redirects to the unfiltered list', function (array $overrides, array $expected): void {
    [$owner, $organization] = alertsOwner();

    actingAs($owner)
        ->post(storeAlertUrl($organization), alertPayload(['name' => 'Estimate warning', ...$overrides]))
        ->assertRedirect(alertsUrl($organization))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', 'Estimate warning created');

    $alert = $organization->run(fn() => Alert::query()->sole());

    expect($alert->active)->toBeTrue()
        ->and($alert->only(array_keys($expected)))->toEqual($expected);
})->with([
    'hours on a task' => [
        ['type' => 'hourly', 'every_hours' => '0.5'],
        ['every_hours' => '0.5', 'thresholds' => null, 'idle_percent' => null, 'idle_after_hours' => null],
    ],
    'task estimate' => [
        ['type' => 'estimate'],
        ['every_hours' => null, 'thresholds' => [50, 80, 100], 'idle_percent' => null, 'idle_after_hours' => null],
    ],
    'idle time' => [
        ['type' => 'idle', 'idle_percent' => 25, 'idle_after_hours' => '3'],
        ['every_hours' => null, 'thresholds' => null, 'idle_percent' => 25, 'idle_after_hours' => '3.0'],
    ],
]);

test('creating an alert keeps only the chosen audience ids', function (): void {
    [$owner, $organization] = alertsOwner();
    $member                 = activeMemberOf($organization);
    $role                   = $organization->run(fn() => Role::factory()->create());

    actingAs($owner)
        ->post(storeAlertUrl($organization), alertPayload([
            'audience'   => 'teams',
            'role_ids'   => [$role->id],
            'member_ids' => [$member->id],
        ]))
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->post(storeAlertUrl($organization), alertPayload([
            'name'       => 'People alert',
            'audience'   => 'people',
            'role_ids'   => [$role->id],
            'member_ids' => [$member->id],
        ]))
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->post(storeAlertUrl($organization), alertPayload([
            'name'       => 'Everyone alert',
            'role_ids'   => [$role->id],
            'member_ids' => [$member->id],
        ]))
        ->assertSessionHasNoErrors();

    $alerts = $organization->run(fn() => Alert::query()->orderBy('id')->get());

    expect($alerts->map->only(['role_ids', 'member_ids'])->all())->toBe([
        ['role_ids' => [$role->id], 'member_ids' => []],
        ['role_ids' => [], 'member_ids' => [$member->id]],
        ['role_ids' => [], 'member_ids' => []],
    ]);
});

test('a new alert is trimmed, always active and listed first', function (): void {
    [$owner, $organization] = alertsOwner();

    $this->travel(-1)->days();
    $organization->run(fn() => Alert::factory()->create(['name' => 'Older alert']));
    $this->travelBack();

    actingAs($owner)
        ->post(storeAlertUrl($organization), alertPayload(['name' => '  Estimate warning  ', 'active' => false]))
        ->assertSessionHasNoErrors();

    $alert = $organization->run(fn() => Alert::query()->latest('id')->first());

    expect($alert->name)->toBe('Estimate warning')
        ->and($alert->active)->toBeTrue();

    actingAs($owner)
        ->get(alertsUrl($organization))
        ->assertInertia(fn(Assert $page) => $page->where('alerts.data.0.name', 'Estimate warning'));
});

test('creating an alert is forbidden without the manage alerts permission', function (): void {
    [, $organization] = alertsOwner();
    $member           = activeMemberOf($organization);

    actingAs($member)
        ->post(storeAlertUrl($organization), alertPayload())
        ->assertForbidden();

    expect($organization->run(fn() => Alert::query()->count()))->toBe(0);
});

test('creating an alert refuses values outside the options or the organization', function (Closure $payload, string $field): void {
    [$owner, $organization] = alertsOwner();
    [, $otherOrganization]  = alertsOwner();

    actingAs($owner)
        ->post(storeAlertUrl($organization), alertPayload($payload($organization, $otherOrganization)))
        ->assertSessionHasErrors($field);

    expect($organization->run(fn() => Alert::query()->count()))->toBe(0);
})->with([
    'repeat every not offered'     => [fn() => ['every_hours' => '5'], 'every_hours'],
    'threshold not offered'        => [fn() => ['type' => 'estimate', 'thresholds' => [33]], 'thresholds.0'],
    'idle percent not offered'     => [fn() => ['type' => 'idle', 'idle_percent' => 35], 'idle_percent'],
    'idle after not offered'       => [fn() => ['type' => 'idle', 'idle_after_hours' => '8'], 'idle_after_hours'],
    'name too long'                => [fn() => ['name' => str_repeat('a', 121)], 'name'],
    'message too long'             => [fn() => ['message' => str_repeat('a', 201)], 'message'],
    'unknown recipient'            => [fn() => ['recipients' => ['client']], 'recipients.0'],
    'too many projects'            => [fn() => ['project_ids' => range(1, 501)], 'project_ids'],
    'archived project'             => [fn(Organization $organization) => ['project_ids' => [$organization->run(fn() => Project::factory()->archived()->create()->id)]], 'project_ids.0'],
    'google calendar project'      => [fn(Organization $organization) => ['project_ids' => [$organization->run(fn() => Project::factory()->create(['name' => Project::CALENDAR_NAME, 'is_calendar' => true])->id)]], 'project_ids.0'],
    'another organization project' => [fn(Organization $organization, Organization $other) => ['project_ids' => [$other->run(fn() => Project::factory()->create()->id)]], 'project_ids.0'],
    'another organization role'    => [fn(Organization $organization, Organization $other) => ['audience' => 'teams', 'role_ids' => [$other->run(fn() => Role::factory()->create()->id)]], 'role_ids.0'],
    'another organization member'  => [fn(Organization $organization, Organization $other) => ['audience' => 'people', 'member_ids' => [activeMemberOf($other)->id]], 'member_ids.0'],
    'deactivated member'           => [function (Organization $organization) {
        $member = activeMemberOf($organization);
        $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

        return ['audience' => 'people', 'member_ids' => [$member->id]];
    }, 'member_ids.0'],
]);

/** @param array<string, string> $query */
function updateAlertUrl(Organization $organization, Alert $alert, array $query = []): string
{
    return route('alerts.update', ['organization' => $organization->slug, 'alert' => $alert->id, ...$query]);
}

test('saving an alert updates its trigger summary and confirms the change', function (): void {
    [$owner, $organization] = alertsOwner();

    $alert = $organization->run(fn() => Alert::factory()->hourly(1)->create(['name' => 'Hourly check-in']));

    actingAs($owner)
        ->put(updateAlertUrl($organization, $alert), alertPayload(['name' => 'Hourly check-in', 'every_hours' => '4']))
        ->assertRedirect(alertsUrl($organization))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', 'Changes saved');

    expect(alertRow($owner, $organization, $alert)['triggerSummary'])->toBe('Every 4h added to a task');
});

test('saving an alert returns to the list with its filters', function (): void {
    [$owner, $organization] = alertsOwner();

    $alert = $organization->run(fn() => Alert::factory()->create());

    actingAs($owner)
        ->put(updateAlertUrl($organization, $alert, ['status' => 'paused', 'type' => 'estimate', 'search' => 'foo']), alertPayload())
        ->assertRedirect(alertsUrl($organization, ['status' => 'paused', 'type' => 'estimate', 'search' => 'foo']));

    actingAs($owner)
        ->put(updateAlertUrl($organization, $alert, ['status' => 'all', 'type' => 'weekly', 'search' => '  ']), alertPayload())
        ->assertRedirect(alertsUrl($organization));
});

test('saving an alert returns to the page of the list it was opened from', function (mixed $page, array $expected): void {
    [$owner, $organization] = alertsOwner();

    $alert = $organization->run(fn() => Alert::factory()->create());

    actingAs($owner)
        ->put(updateAlertUrl($organization, $alert, ['status' => 'paused', 'page' => $page]), alertPayload())
        ->assertRedirect(alertsUrl($organization, ['status' => 'paused', ...$expected]));
})->with([
    'a later page'   => [3, ['page' => 3]],
    'the first page' => [1, []],
    'a made up page' => ['abc', []],
    'a zero page'    => [0, []],
]);

test('saving an alert never changes whether it is active', function (): void {
    [$owner, $organization] = alertsOwner();

    $alert = $organization->run(fn() => Alert::factory()->paused()->create());

    actingAs($owner)
        ->put(updateAlertUrl($organization, $alert), alertPayload(['active' => true]))
        ->assertSessionHasNoErrors();

    expect($organization->run(fn() => $alert->fresh()->active))->toBeFalse();
});

test('saving an alert clears the settings its new type and audience no longer use', function (): void {
    [$owner, $organization] = alertsOwner();

    $role  = $organization->run(fn() => Role::factory()->create());
    $alert = $organization->run(fn() => Alert::factory()->estimate([50, 80])->forTeams($role)->create());

    actingAs($owner)
        ->put(updateAlertUrl($organization, $alert), alertPayload(['type' => 'idle', 'role_ids' => [$role->id]]))
        ->assertSessionHasNoErrors();

    $alert = $organization->run(fn() => $alert->fresh());

    expect($alert->type->value)->toBe('idle')
        ->and($alert->thresholds)->toBeNull()
        ->and($alert->idle_percent)->toBe(20)
        ->and($alert->audience->value)->toBe('everyone')
        ->and($alert->role_ids)->toBe([]);
});

test('saving an alert keeps an archived project it already had but refuses a new one', function (): void {
    [$owner, $organization] = alertsOwner();

    [$picked, $other] = $organization->run(fn() => [
        Project::factory()->archived()->create(),
        Project::factory()->archived()->create(),
    ]);
    $alert = $organization->run(fn() => Alert::factory()->forProjects($picked)->create());

    actingAs($owner)
        ->put(updateAlertUrl($organization, $alert), alertPayload(['project_ids' => [$picked->id]]))
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->put(updateAlertUrl($organization, $alert), alertPayload(['project_ids' => [$picked->id, $other->id]]))
        ->assertSessionHasErrors('project_ids.1');

    expect($organization->run(fn() => $alert->fresh()->project_ids))->toBe([$picked->id]);
});

test('saving another organization alert is not found and saving without permission is forbidden', function (): void {
    [$owner, $organization] = alertsOwner();
    [, $otherOrganization]  = alertsOwner();

    $foreignAlert = $otherOrganization->run(fn() => Alert::factory()->create());
    $alert        = $organization->run(fn() => Alert::factory()->create(['name' => 'Untouched']));

    actingAs($owner)
        ->put(updateAlertUrl($organization, $foreignAlert), alertPayload())
        ->assertNotFound();

    actingAs(activeMemberOf($organization))
        ->put(updateAlertUrl($organization, $alert), alertPayload(['name' => 'Changed']))
        ->assertForbidden();

    expect($organization->run(fn() => $alert->fresh()->name))->toBe('Untouched');
});

function pauseAlertUrl(Organization $organization, Alert $alert): string
{
    return route('alerts.pause', ['organization' => $organization->slug, 'alert' => $alert->id]);
}

function resumeAlertUrl(Organization $organization, Alert $alert): string
{
    return route('alerts.resume', ['organization' => $organization->slug, 'alert' => $alert->id]);
}

function duplicateAlertUrl(Organization $organization, Alert $alert): string
{
    return route('alerts.duplicate', ['organization' => $organization->slug, 'alert' => $alert->id]);
}

function destroyAlertUrl(Organization $organization, Alert $alert): string
{
    return route('alerts.destroy', ['organization' => $organization->slug, 'alert' => $alert->id]);
}

/** @return array<string, mixed> */
function alertSettings(Organization $organization, Alert $alert): array
{
    return $organization->run(fn() => $alert->fresh()->only([
        'name', 'type', 'every_hours', 'thresholds', 'idle_percent', 'idle_after_hours',
        'project_ids', 'audience', 'role_ids', 'member_ids', 'recipients', 'message',
        'name_translations', 'message_translations',
    ]));
}

test('pausing an alert takes it out of the active alerts and returns to the list with its filters', function (): void {
    [$owner, $organization] = alertsOwner();

    $alert = $organization->run(fn() => Alert::factory()->hourly()->create(['name' => 'Hourly check-in']));
    $organization->run(fn() => Alert::factory()->paused()->create());

    actingAs($owner)
        ->from(alertsUrl($organization, ['status' => 'active', 'search' => 'hourly']))
        ->post(pauseAlertUrl($organization, $alert))
        ->assertRedirect(alertsUrl($organization, ['status' => 'active', 'search' => 'hourly']))
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', 'Hourly check-in paused');

    $organization->run(function () use ($alert): void {
        expect($alert->fresh()->active)->toBeFalse()
            ->and(Alert::query()->active()->whereKey($alert->id)->exists())->toBeFalse();
    });

    actingAs($owner)
        ->get(alertsUrl($organization))
        ->assertInertia(fn(Assert $page) => $page->where('counts', ['all' => 2, 'active' => 0, 'paused' => 2]));
});

test('pausing an alert that is already paused keeps it paused', function (): void {
    [$owner, $organization] = alertsOwner();

    $alert = $organization->run(fn() => Alert::factory()->paused()->create(['name' => 'Hourly check-in']));

    actingAs($owner)
        ->post(pauseAlertUrl($organization, $alert))
        ->assertRedirect()
        ->assertInertiaFlash('toast.message', 'Hourly check-in paused');

    expect($organization->run(fn() => $alert->fresh()->active))->toBeFalse();
});

test('resuming an alert puts it back in the active alerts', function (): void {
    [$owner, $organization] = alertsOwner();

    $alert = $organization->run(fn() => Alert::factory()->paused()->create(['name' => 'Hourly check-in']));

    actingAs($owner)
        ->from(alertsUrl($organization, ['status' => 'paused']))
        ->post(resumeAlertUrl($organization, $alert))
        ->assertRedirect(alertsUrl($organization, ['status' => 'paused']))
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', 'Hourly check-in resumed');

    $organization->run(function () use ($alert): void {
        expect($alert->fresh()->active)->toBeTrue()
            ->and(Alert::query()->active()->whereKey($alert->id)->exists())->toBeTrue();
    });
});

test('resuming an alert that is already active keeps it active', function (): void {
    [$owner, $organization] = alertsOwner();

    $alert = $organization->run(fn() => Alert::factory()->create());

    actingAs($owner)
        ->post(resumeAlertUrl($organization, $alert))
        ->assertRedirect();

    expect($organization->run(fn() => $alert->fresh()->active))->toBeTrue();
});

test('pausing and resuming change nothing but whether the alert is active', function (): void {
    [$owner, $organization] = alertsOwner();

    $role  = $organization->run(fn() => Role::factory()->create());
    $alert = $organization->run(fn() => Alert::factory()->estimate([50, 80])->forTeams($role)->notifying(AlertRecipient::Member)->create());

    $before = alertSettings($organization, $alert);

    actingAs($owner)->post(pauseAlertUrl($organization, $alert));
    expect(alertSettings($organization, $alert))->toEqual($before);

    actingAs($owner)->post(resumeAlertUrl($organization, $alert));
    expect(alertSettings($organization, $alert))->toEqual($before);
});

test('a custom role holding the manage alerts permission can pause and resume an alert', function (): void {
    [, $organization] = alertsOwner();

    $role = $organization->run(fn() => Role::factory()->withPermissions(OrganizationPermission::ManageAlerts)->create());
    $user = User::factory()->create();
    $organization->users()->attach($user, ['role_id' => $role->id]);

    $alert = $organization->run(fn() => Alert::factory()->create());

    actingAs($user)->post(pauseAlertUrl($organization, $alert))->assertRedirect();
    expect($organization->run(fn() => $alert->fresh()->active))->toBeFalse();

    actingAs($user)->post(resumeAlertUrl($organization, $alert))->assertRedirect();
    expect($organization->run(fn() => $alert->fresh()->active))->toBeTrue();
});

test('pausing or resuming without the manage alerts permission is forbidden', function (): void {
    [, $organization] = alertsOwner();
    $member           = activeMemberOf($organization);

    $active = $organization->run(fn() => Alert::factory()->create());
    $paused = $organization->run(fn() => Alert::factory()->paused()->create());

    actingAs($member)->post(pauseAlertUrl($organization, $active))->assertForbidden();
    actingAs($member)->post(resumeAlertUrl($organization, $paused))->assertForbidden();

    $organization->run(function () use ($active, $paused): void {
        expect($active->fresh()->active)->toBeTrue()
            ->and($paused->fresh()->active)->toBeFalse();
    });
});

test('pausing or resuming a missing or another organization alert is not found', function (): void {
    [$owner, $organization] = alertsOwner();
    [, $otherOrganization]  = alertsOwner();

    $foreignAlert = $otherOrganization->run(fn() => Alert::factory()->create());

    actingAs($owner)
        ->post(route('alerts.pause', ['organization' => $organization->slug, 'alert' => 999999]))
        ->assertNotFound();

    actingAs($owner)
        ->post(route('alerts.resume', ['organization' => $organization->slug, 'alert' => 999999]))
        ->assertNotFound();

    actingAs($owner)->post(pauseAlertUrl($organization, $foreignAlert))->assertNotFound();
    actingAs($owner)->post(resumeAlertUrl($organization, $foreignAlert))->assertNotFound();

    expect($otherOrganization->run(fn() => $foreignAlert->fresh()->active))->toBeTrue();
});

test('deleting an alert removes it and returns to the list with its filters', function (): void {
    [$owner, $organization] = alertsOwner();

    $alert = $organization->run(fn() => Alert::factory()->idle()->create(['name' => 'Idle warning']));
    $organization->run(fn() => Alert::factory()->create());

    actingAs($owner)
        ->from(alertsUrl($organization, ['type' => 'idle', 'search' => 'idle']))
        ->delete(destroyAlertUrl($organization, $alert))
        ->assertRedirect(alertsUrl($organization, ['type' => 'idle', 'search' => 'idle']))
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', 'Idle warning deleted');

    $this->assertModelMissing($alert);

    actingAs($owner)
        ->get(alertsUrl($organization))
        ->assertInertia(fn(Assert $page) => $page->where('counts', ['all' => 1, 'active' => 1, 'paused' => 0]));
});

test('deleting the only alert leaves an empty list', function (): void {
    [$owner, $organization] = alertsOwner();

    $alert = $organization->run(fn() => Alert::factory()->create());

    actingAs($owner)->delete(destroyAlertUrl($organization, $alert))->assertRedirect();

    actingAs($owner)
        ->get(alertsUrl($organization))
        ->assertInertia(fn(Assert $page) => $page
            ->has('alerts.data', 0)
            ->where('counts', ['all' => 0, 'active' => 0, 'paused' => 0]));
});

test('a custom role holding the manage alerts permission can delete an alert', function (): void {
    [, $organization] = alertsOwner();

    $role = $organization->run(fn() => Role::factory()->withPermissions(OrganizationPermission::ManageAlerts)->create());
    $user = User::factory()->create();
    $organization->users()->attach($user, ['role_id' => $role->id]);

    $alert = $organization->run(fn() => Alert::factory()->create());

    actingAs($user)->delete(destroyAlertUrl($organization, $alert))->assertRedirect();

    $this->assertModelMissing($alert);
});

test('deleting an alert without the manage alerts permission is forbidden', function (): void {
    [, $organization] = alertsOwner();

    $alert = $organization->run(fn() => Alert::factory()->create());

    actingAs(activeMemberOf($organization))
        ->delete(destroyAlertUrl($organization, $alert))
        ->assertForbidden();

    $this->assertModelExists($alert);
});

test('deleting a missing or another organization alert is not found', function (): void {
    [$owner, $organization] = alertsOwner();
    [, $otherOrganization]  = alertsOwner();

    $foreignAlert = $otherOrganization->run(fn() => Alert::factory()->create());

    actingAs($owner)
        ->delete(route('alerts.destroy', ['organization' => $organization->slug, 'alert' => 999999]))
        ->assertNotFound();

    actingAs($owner)->delete(destroyAlertUrl($organization, $foreignAlert))->assertNotFound();

    $this->assertModelExists($foreignAlert);
});

test('duplicating an alert creates a paused copy with every setting, listed first', function (): void {
    [$owner, $organization] = alertsOwner();

    [$project, $role] = $organization->run(fn() => [Project::factory()->create(), Role::factory()->create()]);
    $alert            = $organization->run(fn() => Alert::factory()
        ->estimate([50, 80])
        ->forProjects($project)
        ->forTeams($role)
        ->notifying(AlertRecipient::Member, AlertRecipient::Manager)
        ->translated()
        ->create(['name' => 'Estimate warning', 'message' => 'Heads up, {member}', 'created_at' => now()->subDay()]));

    $before = alertSettings($organization, $alert);

    actingAs($owner)
        ->from(alertsUrl($organization, ['status' => 'paused']))
        ->post(duplicateAlertUrl($organization, $alert))
        ->assertRedirect(alertsUrl($organization, ['status' => 'paused']))
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', 'Estimate warning duplicated');

    $copy = $organization->run(fn() => Alert::query()->whereKeyNot($alert->id)->sole());

    expect($copy->active)->toBeFalse()
        ->and(alertSettings($organization, $copy))->toEqual([...$before, 'name' => 'Estimate warning copy'])
        ->and(alertSettings($organization, $alert))->toEqual($before)
        ->and($organization->run(fn() => $alert->fresh()->active))->toBeTrue();

    actingAs($owner)
        ->get(alertsUrl($organization))
        ->assertInertia(fn(Assert $page) => $page->where('alerts.data.0.id', $copy->id));
});

test('a duplicated alert name stays within one hundred twenty characters', function (string $name, string $expected): void {
    [$owner, $organization] = alertsOwner();

    $alert = $organization->run(fn() => Alert::factory()->create(['name' => $name]));

    actingAs($owner)->post(duplicateAlertUrl($organization, $alert))->assertRedirect();

    $copy = $organization->run(fn() => Alert::query()->whereKeyNot($alert->id)->sole());

    expect($copy->name)->toBe($expected)
        ->and(mb_strlen($copy->name))->toBeLessThanOrEqual(120);
})->with([
    'long name'      => [str_repeat('a', 120), str_repeat('a', 115) . ' copy'],
    'multibyte name' => [str_repeat('é', 120), str_repeat('é', 115) . ' copy'],
    'already a copy' => ['Hourly check-in copy', 'Hourly check-in copy copy'],
]);

test('duplicating an alert twice gives two copies', function (): void {
    [$owner, $organization] = alertsOwner();

    $alert = $organization->run(fn() => Alert::factory()->create(['name' => 'Hourly check-in']));

    actingAs($owner)->post(duplicateAlertUrl($organization, $alert));
    actingAs($owner)->post(duplicateAlertUrl($organization, $alert));

    expect($organization->run(fn() => Alert::query()->where('name', 'Hourly check-in copy')->count()))->toBe(2);
});

test('a custom role holding the manage alerts permission can duplicate an alert', function (): void {
    [, $organization] = alertsOwner();

    $role = $organization->run(fn() => Role::factory()->withPermissions(OrganizationPermission::ManageAlerts)->create());
    $user = User::factory()->create();
    $organization->users()->attach($user, ['role_id' => $role->id]);

    $alert = $organization->run(fn() => Alert::factory()->create());

    actingAs($user)->post(duplicateAlertUrl($organization, $alert))->assertRedirect();

    expect($organization->run(fn() => Alert::query()->count()))->toBe(2);
});

test('duplicating an alert without the manage alerts permission is forbidden', function (): void {
    [, $organization] = alertsOwner();

    $alert = $organization->run(fn() => Alert::factory()->create());

    actingAs(activeMemberOf($organization))
        ->post(duplicateAlertUrl($organization, $alert))
        ->assertForbidden();

    expect($organization->run(fn() => Alert::query()->count()))->toBe(1);
});

test('duplicating a missing or another organization alert is not found', function (): void {
    [$owner, $organization] = alertsOwner();
    [, $otherOrganization]  = alertsOwner();

    $foreignAlert = $otherOrganization->run(fn() => Alert::factory()->create());

    actingAs($owner)
        ->post(route('alerts.duplicate', ['organization' => $organization->slug, 'alert' => 999999]))
        ->assertNotFound();

    actingAs($owner)->post(duplicateAlertUrl($organization, $foreignAlert))->assertNotFound();

    expect($organization->run(fn() => Alert::query()->count()))->toBe(0)
        ->and($otherOrganization->run(fn() => Alert::query()->count()))->toBe(1);
});

test('each alert type offers its default message and variables in order', function (): void {
    [$owner, $organization] = alertsOwner();

    actingAs($owner)
        ->get(route('alerts.create', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('formOptions.types.0.defaultMessage', 'You have added {hours} to {task}. Check the description is still accurate.')
            ->where('formOptions.types.0.variables', ['{member}', '{task}', '{project}', '{hours}'])
            ->where('formOptions.types.1.defaultMessage', 'You have used {percent} of the {estimate} estimate for {task}.')
            ->where('formOptions.types.1.variables', ['{member}', '{task}', '{project}', '{percent}', '{estimate}', '{tracked}'])
            ->where('formOptions.types.2.defaultMessage', 'Your idle time today is {idle}. Pause the timer when you step away.')
            ->where('formOptions.types.2.variables', ['{member}', '{idle}', '{tracked}']));
});

test('an incomplete alert shows the message for what is missing and is not saved', function (string $method, array $overrides, string $field, string $message): void {
    [$owner, $organization] = alertsOwner();

    $alert = $organization->run(fn() => Alert::factory()->create(['name' => 'Untouched']));
    $url   = $method === 'post' ? storeAlertUrl($organization) : updateAlertUrl($organization, $alert);

    actingAs($owner)
        ->{$method}($url, alertPayload($overrides))
        ->assertSessionHasErrors([$field => $message]);

    $alerts = $organization->run(fn() => Alert::query()->get());

    expect($alerts)->toHaveCount(1)
        ->and($alerts->first()->name)->toBe('Untouched');
})->with(['post', 'put'])->with([
    'no name'          => [['name' => '   '], 'name', 'Give the alert a name.'],
    'no threshold'     => [['type' => 'estimate', 'thresholds' => []], 'thresholds', 'Pick at least one threshold.'],
    'no team'          => [['audience' => 'teams', 'role_ids' => []], 'role_ids', 'Choose at least one team.'],
    'no member'        => [['audience' => 'people', 'member_ids' => []], 'member_ids', 'Choose at least one member.'],
    'message of space' => [['message' => '   '], 'message', 'Write the message people will see.'],
    'no recipient'     => [['recipients' => []], 'recipients', 'Pick at least one recipient.'],
]);

test('fields the chosen type and audience do not use are not validated', function (): void {
    [$owner, $organization] = alertsOwner();

    actingAs($owner)
        ->post(storeAlertUrl($organization), alertPayload([
            'type'       => 'hourly',
            'thresholds' => [],
            'audience'   => 'everyone',
            'role_ids'   => [],
            'member_ids' => [],
        ]))
        ->assertSessionHasNoErrors();
});

test('the alert sheet offers the archived projects an alert still has so they can be removed', function (): void {
    [$owner, $organization] = alertsOwner();

    [$archived, $otherArchived] = $organization->run(fn() => [
        Project::factory()->archived()->create(['name' => 'Old website']),
        Project::factory()->archived()->create(),
    ]);
    $alert = $organization->run(fn() => Alert::factory()->forProjects($archived)->create());

    actingAs($owner)
        ->get(route('alerts.edit', ['organization' => $organization->slug, 'alert' => $alert->id]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('editor.alert.project_ids', [$archived->id])
            ->where('editor.archivedProjects', [['value' => (string) $archived->id, 'label' => 'Old website']])
            ->where('editor.summary.projectsLabel', 'No active projects'));

    actingAs($owner)
        ->get(route('alerts.create', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('editor.archivedProjects', []));

    actingAs($owner)
        ->put(updateAlertUrl($organization, $alert), alertPayload(['project_ids' => []]))
        ->assertSessionHasNoErrors();

    expect(alertRow($owner, $organization, $alert)['projectsLabel'])->toBe('All active projects');
});

test('creating an alert saves the Portuguese and Spanish variants and drops blank or unsupported ones', function (): void {
    [$owner, $organization] = alertsOwner();

    actingAs($owner)
        ->post(storeAlertUrl($organization), alertPayload([
            'name_translations'    => ['pt' => '  Verificação  ', 'es' => '', 'fr' => 'Vérification'],
            'message_translations' => ['pt' => 'Você registrou {hours} em {task}.', 'es' => '   '],
        ]))
        ->assertSessionHasNoErrors();

    $alert = $organization->run(fn() => Alert::query()->sole());

    expect($alert->name_translations)->toBe(['pt' => 'Verificação'])
        ->and($alert->message_translations)->toBe(['pt' => 'Você registrou {hours} em {task}.']);
});

test('an alert without variants stores none', function (): void {
    [$owner, $organization] = alertsOwner();

    actingAs($owner)
        ->post(storeAlertUrl($organization), alertPayload(['name_translations' => ['pt' => '', 'es' => '']]))
        ->assertSessionHasNoErrors();

    $alert = $organization->run(fn() => Alert::query()->sole());

    expect($alert->name_translations)->toBeNull()
        ->and($alert->message_translations)->toBeNull();
});

test('a variant longer than the default limits is refused', function (array $overrides, string $field): void {
    [$owner, $organization] = alertsOwner();

    actingAs($owner)
        ->post(storeAlertUrl($organization), alertPayload($overrides))
        ->assertSessionHasErrors($field);

    expect($organization->run(fn() => Alert::query()->count()))->toBe(0);
})->with([
    'name'    => [['name_translations' => ['es' => str_repeat('a', 121)]], 'name_translations.es'],
    'message' => [['message_translations' => ['pt' => str_repeat('a', 201)]], 'message_translations.pt'],
]);

test('saving an alert updates and clears its variants', function (): void {
    [$owner, $organization] = alertsOwner();

    $alert = $organization->run(fn() => Alert::factory()->hourly(1)->translated()->create());

    actingAs($owner)
        ->put(updateAlertUrl($organization, $alert), alertPayload([
            'name_translations'    => ['pt' => 'Novo nome', 'es' => ''],
            'message_translations' => ['pt' => '', 'es' => ''],
        ]))
        ->assertSessionHasNoErrors();

    $settings = alertSettings($organization, $alert);

    expect($settings['name_translations'])->toBe(['pt' => 'Novo nome'])
        ->and($settings['message_translations'])->toBeNull();
});

test('saving an alert keeps the variants it was not sent', function (array $sent, array $expected): void {
    [$owner, $organization] = alertsOwner();

    $alert  = $organization->run(fn() => Alert::factory()->hourly()->translated()->create());
    $stored = alertSettings($organization, $alert);

    actingAs($owner)
        ->put(updateAlertUrl($organization, $alert), alertPayload($sent))
        ->assertSessionHasNoErrors();

    $settings = alertSettings($organization, $alert);

    expect($settings['name_translations'])->toBe($expected['name_translations'] ?? $stored['name_translations'])
        ->and($settings['message_translations'])->toBe($stored['message_translations']);
})->with([
    'no translation keys'    => [[], []],
    'only name translations' => [
        ['name_translations' => ['pt' => 'Novo nome', 'es' => '']],
        ['name_translations' => ['pt' => 'Novo nome']],
    ],
]);

test('the alert sheet returns the stored variants and the default messages per language', function (): void {
    [$owner, $organization] = alertsOwner();

    $alert = $organization->run(fn() => Alert::factory()->hourly(1)->translated()->create());

    actingAs($owner)
        ->get(route('alerts.edit', ['organization' => $organization->slug, 'alert' => $alert->id]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('editor.alert.name_translations', ['pt' => 'Verificação de horas', 'es' => 'Revisión de horas'])
            ->where('editor.alert.message_translations.pt', 'Você registrou {hours} em {task}. Confira se a descrição ainda está correta.')
            ->where('formOptions.types.0.defaultMessages.pt', 'Você adicionou {hours} a {task}. Confirme se a descrição ainda está correta.')
            ->where('formOptions.types.0.defaultMessages.es', 'Has añadido {hours} a {task}. Comprueba que la descripción sigue siendo correcta.'));
});

test('translations that are not a list by language are refused', function (string $field): void {
    [$owner, $organization] = alertsOwner();

    actingAs($owner)
        ->post(route('alerts.store', ['organization' => $organization->slug]), [$field => 'Olá'])
        ->assertSessionHasErrors($field);

    expect($organization->run(fn() => Alert::query()->count()))->toBe(0);
})->with(['name_translations', 'message_translations']);
