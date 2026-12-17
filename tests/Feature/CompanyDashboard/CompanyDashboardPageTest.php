<?php

declare(strict_types = 1);

use App\Actions\ActivitySummary\ReadActivitySlots;
use App\Actions\Dashboard\MeasureManualSeconds;
use App\Actions\Dashboard\MeasureTrackedTime;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('the page carries the header context, team options and an export link, with every card deferred', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-05 12:00:00', 'UTC'));

    $owner        = User::factory()->withOrganization('Acme')->create();
    $organization = $owner->currentOrganization;
    activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $organization->run(fn() => Role::factory()->create(['name' => 'Empty role', 'slug' => 'empty-role']));

    $response = actingAs($owner)->get(companyDashboardUrl($organization, ['role' => DefaultOrganizationRoles::MANAGER]))
        ->assertOk();

    expect($response->viewData('page')['deferredProps'])->toEqual([
        'time'           => ['kpis', 'timeAllocation', 'utilization', 'manualTime'],
        'timeByProject'  => ['timeByProject'],
        'overwork'       => ['overwork'],
        'focus'          => ['focus'],
        'risk'           => ['risk'],
        'needsAttention' => ['needsAttention'],
        'securityItems'  => ['securityItems'],
    ]);

    $response
        ->assertInertia(fn(Assert $page) => $page
            ->component('dashboard/company')
            ->where('companyName', 'Acme')
            ->where('period', 'month')
            ->where('timezone', 'UTC')
            ->where('window.days', 5)
            ->where('filters.role', DefaultOrganizationRoles::MANAGER)
            ->where('roles', [
                ['slug' => DefaultOrganizationRoles::OWNER, 'name' => 'Owner'],
                ['slug' => DefaultOrganizationRoles::MANAGER, 'name' => 'Product Manager'],
            ])
            ->missing('kpis'));
});

test('the time widgets load together and measure the current period once', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-05 12:00:00', 'UTC'));

    $owner = User::factory()->withOrganization()->create();
    activeMemberOf($owner->currentOrganization);

    $url  = companyDashboardUrl($owner->currentOrganization);
    $page = actingAs($owner)->get($url)->assertOk()->viewData('page');

    // One call for the current period, shared by the three widgets, one for the KPI comparison,
    // one for the KPI monthly average, fixed to the last 30 days, and one for utilization, which
    // leaves out today because it is still in progress.
    $measureTrackedTime = Mockery::mock(MeasureTrackedTime::class, [app(ReadActivitySlots::class), app(MeasureManualSeconds::class)])->makePartial();
    $measureTrackedTime->shouldReceive('perPerson')->times(4)->passthru();
    $this->instance(MeasureTrackedTime::class, $measureTrackedTime);

    actingAs($owner)
        ->get($url, [
            'X-Inertia'                   => 'true',
            'X-Inertia-Version'           => $page['version'],
            'X-Inertia-Partial-Component' => 'dashboard/company',
            'X-Inertia-Partial-Data'      => 'kpis,timeAllocation,utilization',
        ])
        ->assertOk()
        ->assertJsonStructure(['props' => ['kpis', 'timeAllocation', 'utilization']]);
});

test('a team that does not belong to the workspace is rejected', function (): void {
    $owner = User::factory()->withOrganization()->create();
    $other = User::factory()->withOrganization()->create()->currentOrganization;
    $other->run(fn() => Role::factory()->create(['name' => 'Elsewhere', 'slug' => 'elsewhere']));

    actingAs($owner)->get(companyDashboardUrl($owner->currentOrganization, ['role' => 'elsewhere']))
        ->assertSessionHasErrors('role');
});
