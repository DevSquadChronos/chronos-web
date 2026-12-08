<?php

declare(strict_types = 1);

use App\Models\Alert;
use App\Models\Organization;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

/** @return array{0: User, 1: Organization} */
function qaAlertsOwner(): array
{
    $owner = User::factory()->withOrganization()->create();

    return [$owner, $owner->currentOrganization];
}

/**
 * @param array<string, mixed> $overrides
 * @return array<string, mixed>
 */
function qaAlertPayload(array $overrides = []): array
{
    return [
        'name'             => 'QA hourly',
        'type'             => 'hourly',
        'every_hours'      => '0.1',
        'thresholds'       => [1],
        'idle_percent'     => 1,
        'idle_after_hours' => '0.1',
        'project_ids'      => [],
        'audience'         => 'everyone',
        'role_ids'         => [],
        'member_ids'       => [],
        'recipients'       => ['member'],
        'message'          => 'You have added {hours} to {task}. Check the description is still accurate.',
        ...$overrides,
    ];
}

test('the alert sheet offers the short QA windows outside production', function (): void {
    [$owner, $organization] = qaAlertsOwner();

    actingAs($owner)
        ->get(route('alerts.create', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('formOptions.triggers.everyHours.0', '0.1')
            ->where('formOptions.triggers.thresholds.0', 1));
});

test('the normal store accepts the short QA windows outside production', function (array $overrides, array $expected): void {
    [$owner, $organization] = qaAlertsOwner();

    actingAs($owner)
        ->post(route('alerts.store', ['organization' => $organization->slug]), qaAlertPayload($overrides))
        ->assertRedirect(route('alerts.index', ['organization' => $organization->slug]))
        ->assertSessionHasNoErrors();

    $alert = $organization->run(fn() => Alert::query()->sole());

    expect($alert->only(array_keys($expected)))->toEqual($expected);
})->with([
    'hourly 6 minutes' => [
        ['type' => 'hourly', 'every_hours' => '0.1'],
        ['every_hours' => '0.1', 'thresholds' => null, 'idle_percent' => null, 'idle_after_hours' => null],
    ],
    'estimate 1 percent' => [
        ['type' => 'estimate', 'thresholds' => [1]],
        ['every_hours' => null, 'thresholds' => [1], 'idle_percent' => null, 'idle_after_hours' => null],
    ],
    'idle 1 percent after 6 minutes' => [
        ['type' => 'idle', 'idle_percent' => 1, 'idle_after_hours' => '0.1'],
        ['every_hours' => null, 'thresholds' => null, 'idle_percent' => 1, 'idle_after_hours' => '0.1'],
    ],
]);

test('the sheet hides the short QA windows in production', function (): void {
    [$owner, $organization] = qaAlertsOwner();

    app()->detectEnvironment(fn() => 'production');

    actingAs($owner)
        ->get(route('alerts.create', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('formOptions.triggers.everyHours.0', '0.5')
            ->where('formOptions.triggers.everyHours', fn($options) => !in_array('0.1', $options->all(), true)));
});

test('the normal store rejects the short QA windows in production', function (array $overrides, string $field): void {
    [$owner, $organization] = qaAlertsOwner();

    app()->detectEnvironment(fn() => 'production');

    // Flipping the env off "testing" re-enables CSRF, so a valid token is supplied.
    actingAs($owner)
        ->withSession(['_token' => 'qa-csrf'])
        ->post(
            route('alerts.store', ['organization' => $organization->slug]),
            [...qaAlertPayload($overrides), '_token' => 'qa-csrf'],
        )
        ->assertSessionHasErrors($field);

    expect($organization->run(fn() => Alert::query()->count()))->toBe(0);
})->with([
    'hourly'   => [['type' => 'hourly', 'every_hours' => '0.1'], 'every_hours'],
    'estimate' => [['type' => 'estimate', 'thresholds' => [1]], 'thresholds.0'],
    'idle'     => [['type' => 'idle', 'idle_percent' => 1, 'idle_after_hours' => '0.1'], 'idle_percent'],
]);

test('the summary accepts the short QA windows outside production', function (array $overrides): void {
    [$owner, $organization] = qaAlertsOwner();

    actingAs($owner)
        ->postJson(route('alerts.summary', ['organization' => $organization->slug]), qaAlertPayload($overrides))
        ->assertOk();
})->with([
    'hourly 6 minutes'               => [['type' => 'hourly', 'every_hours' => '0.1']],
    'estimate 1 percent'             => [['type' => 'estimate', 'thresholds' => [1]]],
    'idle 1 percent after 6 minutes' => [['type' => 'idle', 'idle_percent' => 1, 'idle_after_hours' => '0.1']],
]);

test('the summary rejects the short QA windows in production', function (array $overrides, string $field): void {
    [$owner, $organization] = qaAlertsOwner();

    app()->detectEnvironment(fn() => 'production');

    // Flipping the env off "testing" re-enables CSRF, so a valid token is supplied.
    actingAs($owner)
        ->withSession(['_token' => 'qa-csrf'])
        ->postJson(
            route('alerts.summary', ['organization' => $organization->slug]),
            qaAlertPayload($overrides),
            ['X-CSRF-TOKEN' => 'qa-csrf'],
        )
        ->assertSessionHasErrors($field);
})->with([
    'hourly'   => [['type' => 'hourly', 'every_hours' => '0.1'], 'every_hours'],
    'estimate' => [['type' => 'estimate', 'thresholds' => [1]], 'thresholds.0'],
    'idle'     => [['type' => 'idle', 'idle_percent' => 1, 'idle_after_hours' => '0.1'], 'idle_percent'],
]);
