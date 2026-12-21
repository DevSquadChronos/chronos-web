<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Features\ProductManagerReportingLine;
use App\Models\Device;
use App\Models\DeviceCheckIn;
use App\Models\Organization;
use App\Models\Project;
use App\Models\SuspiciousActivityEvent;
use App\Models\Task;
use App\Models\TrackingSession;
use App\Models\UsbDeviceEvent;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-06 23:59:00', 'UTC'));
});

/**
 * @return array{organization: Organization, owner: User, manager: User, otherManager: User, developer: User, outsider: User, alpha: Project, gamma: Project}
 */
function productManagerWorkspace(): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $otherManager = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $developer    = activeMemberOf($organization);
    $outsider     = activeMemberOf($organization);
    $manager->update(['current_organization_id' => $organization->id]);

    [$alpha, $gamma] = $organization->run(fn(): array => [
        Project::factory()->create(['name' => 'Alpha']),
        Project::factory()->create(['name' => 'Gamma']),
    ]);

    foreach ([$manager, $otherManager, $owner, $developer] as $member) {
        attachToProject($organization, $alpha, $member);
    }

    attachToProject($organization, $gamma, $developer);
    attachToProject($organization, $gamma, $outsider);

    return compact('organization', 'owner', 'manager', 'otherManager', 'developer', 'outsider', 'alpha', 'gamma');
}

function hoursOn(Organization $organization, User $member, Project $project, string $startedAt, float $hours): void
{
    userDashboardEntry($organization, $member, CarbonImmutable::parse($startedAt, 'UTC'), (int) ($hours * 3600), ['project_id' => $project->id]);
}

test('a product manager sees only the people they manage and only time on their projects', function (): void {
    ['organization' => $organization, 'owner' => $owner, 'manager' => $manager, 'otherManager' => $otherManager, 'developer' => $developer, 'outsider' => $outsider, 'alpha' => $alpha, 'gamma' => $gamma] = productManagerWorkspace();

    hoursOn($organization, $manager, $alpha, '2026-11-03 09:00', 2);
    hoursOn($organization, $otherManager, $alpha, '2026-11-03 09:00', 3);
    hoursOn($organization, $owner, $alpha, '2026-11-03 09:00', 4);
    hoursOn($organization, $developer, $alpha, '2026-11-03 09:00', 5);
    hoursOn($organization, $developer, $gamma, '2026-11-04 09:00', 7);
    hoursOn($organization, $outsider, $gamma, '2026-11-04 09:00', 6);

    $kpis          = companyDashboardSlot($manager, 'kpis');
    $timeByProject = companyDashboardSlot($manager, 'timeByProject');
    $allocation    = companyDashboardSlot($manager, 'timeAllocation');
    $utilization   = companyDashboardSlot($manager, 'utilization');

    expect($kpis['trackedSeconds'])->toBe(5 * 3600)
        ->and($kpis['activeMembers'])->toBe(1)
        ->and(collect($timeByProject['rows'])->pluck('name')->all())->toBe(['Alpha'])
        ->and($timeByProject['rows'][0]['people'])->toBe(1)
        ->and($timeByProject['totalProjects'])->toBe(1)
        ->and($allocation['trackedSeconds'])->toBe(5 * 3600)
        ->and(collect($utilization['teams'])->pluck('slug')->all())->toBe([DefaultOrganizationRoles::MEMBER]);
});

test('the owner still sees the whole workspace', function (): void {
    ['organization' => $organization, 'owner' => $owner, 'manager' => $manager, 'developer' => $developer, 'outsider' => $outsider, 'alpha' => $alpha, 'gamma' => $gamma] = productManagerWorkspace();

    hoursOn($organization, $manager, $alpha, '2026-11-03 09:00', 2);
    hoursOn($organization, $developer, $gamma, '2026-11-04 09:00', 7);
    hoursOn($organization, $outsider, $gamma, '2026-11-04 09:00', 6);

    expect(companyDashboardSlot($owner, 'kpis')['trackedSeconds'])->toBe(15 * 3600);
});

test('a workspace admin sees the whole workspace like the owner', function (): void {
    ['organization' => $organization, 'manager' => $manager, 'developer' => $developer, 'outsider' => $outsider, 'alpha' => $alpha, 'gamma' => $gamma] = productManagerWorkspace();

    $admin = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $admin->update(['current_organization_id' => $organization->id]);

    hoursOn($organization, $manager, $alpha, '2026-11-03 09:00', 2);
    hoursOn($organization, $developer, $gamma, '2026-11-04 09:00', 7);
    hoursOn($organization, $outsider, $gamma, '2026-11-04 09:00', 6);

    expect(companyDashboardSlot($admin, 'kpis')['trackedSeconds'])->toBe(15 * 3600)
        ->and(companyDashboardSlot($admin, 'timeByProject')['totalProjects'])->toBe(2);
});

test('a product manager on no project sees an empty company dashboard', function (): void {
    ['organization' => $organization, 'developer' => $developer, 'alpha' => $alpha] = productManagerWorkspace();

    $loner = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $loner->update(['current_organization_id' => $organization->id]);

    hoursOn($organization, $developer, $alpha, '2026-11-03 09:00', 5);

    expect(companyDashboardSlot($loner, 'kpis')['trackedSeconds'])->toBe(0)
        ->and(companyDashboardSlot($loner, 'timeByProject')['totalProjects'])->toBe(0);
});

test('overwork counts every hour of a managed person, on any project', function (): void {
    ['organization' => $organization, 'manager' => $manager, 'developer' => $developer, 'outsider' => $outsider, 'alpha' => $alpha, 'gamma' => $gamma] = productManagerWorkspace();

    foreach (range(2, 6) as $day) {
        hoursOn($organization, $developer, $alpha, "2026-11-0{$day} 08:00", 4);
        hoursOn($organization, $developer, $gamma, "2026-11-0{$day} 13:00", 6);
        hoursOn($organization, $outsider, $gamma, "2026-11-0{$day} 08:00", 10);
    }

    expect(companyDashboardSlot($manager, 'overwork', ['period' => 'week'])['over45h'])->toBe(1)
        ->and(companyDashboardSlot($manager, 'kpis', ['period' => 'week'])['trackedSeconds'])->toBe(20 * 3600);
});

test('utilization counts every hour of a managed person, on any project', function (): void {
    ['organization' => $organization, 'manager' => $manager, 'developer' => $developer, 'outsider' => $outsider, 'alpha' => $alpha, 'gamma' => $gamma] = productManagerWorkspace();

    hoursOn($organization, $developer, $alpha, '2026-11-03 09:00', 5);
    hoursOn($organization, $developer, $gamma, '2026-11-04 09:00', 7);
    hoursOn($organization, $outsider, $gamma, '2026-11-04 09:00', 6);

    $teams = collect(companyDashboardSlot($manager, 'utilization')['teams']);

    expect($teams->pluck('slug')->all())->toBe([DefaultOrganizationRoles::MEMBER])
        ->and($teams->first()['trackedSeconds'])->toBe(12 * 3600);
});

test('tracking now only counts managed people running a session on the product manager projects', function (): void {
    ['organization' => $organization, 'manager' => $manager, 'developer' => $developer, 'outsider' => $outsider, 'alpha' => $alpha, 'gamma' => $gamma] = productManagerWorkspace();

    $organization->run(function () use ($developer, $outsider, $gamma): void {
        $gammaTask = Task::factory()->create(['project_id' => $gamma->id]);

        TrackingSession::factory()->startedBy($developer)->syncedAt(now())->create(['task_id' => $gammaTask->id]);
        TrackingSession::factory()->startedBy($outsider)->syncedAt(now())->create(['task_id' => $gammaTask->id]);
    });

    expect(companyDashboardSlot($manager, 'kpis')['trackingNow'])->toBe(0);

    $organization->run(function () use ($developer, $alpha): void {
        $alphaTask = Task::factory()->create(['project_id' => $alpha->id]);

        TrackingSession::factory()->startedBy($developer)->syncedAt(now())->create(['task_id' => $alphaTask->id]);
    });

    expect(companyDashboardSlot($manager, 'kpis')['trackingNow'])->toBe(1);
});

test('risk signals only count managed people', function (): void {
    ['organization' => $organization, 'owner' => $owner, 'manager' => $manager, 'otherManager' => $otherManager, 'developer' => $developer, 'outsider' => $outsider] = productManagerWorkspace();
    overrideOrganizationPermission($organization, $manager, OrganizationPermission::ViewSecurityEvents, true);

    $organization->run(function () use ($owner, $otherManager, $developer, $outsider): void {
        foreach ([$owner, $otherManager, $developer, $outsider] as $member) {
            UsbDeviceEvent::factory()->by($member)->create(['occurred_at' => '2026-11-03 10:00:00']);
        }
    });

    expect(companyDashboardSlot($manager, 'risk')['externalDevices']['count'])->toBe(1);
});

test('agent coverage only counts the devices of managed people', function (): void {
    ['organization' => $organization, 'owner' => $owner, 'manager' => $manager, 'otherManager' => $otherManager, 'developer' => $developer, 'outsider' => $outsider] = productManagerWorkspace();
    overrideOrganizationPermission($organization, $manager, OrganizationPermission::ViewSecurityEvents, true);

    $organization->run(function () use ($owner, $otherManager, $developer, $outsider): void {
        foreach ([$owner, $otherManager, $developer, $outsider] as $member) {
            DeviceCheckIn::factory()->for(Device::factory()->forMember($member)->create())->create();
        }
    });

    expect(companyDashboardSlot($manager, 'risk')['agentCoverage'])->toBe(['reporting' => 1, 'total' => 1]);
});

test('a former member who tracked time on the product manager projects is still counted', function (): void {
    ['organization' => $organization, 'manager' => $manager, 'alpha' => $alpha] = productManagerWorkspace();
    $former                                                                     = User::factory()->create();

    hoursOn($organization, $former, $alpha, '2026-11-03 09:00', 3);

    expect(companyDashboardSlot($manager, 'kpis')['trackedSeconds'])->toBe(3 * 3600);
});

test('a deactivated member who tracked time on the product manager projects is still counted', function (): void {
    ['organization' => $organization, 'manager' => $manager, 'alpha' => $alpha] = productManagerWorkspace();
    $deactivated                                                                = activeMemberOf($organization);
    $organization->users()->updateExistingPivot($deactivated, ['deactivated_at' => now()]);

    hoursOn($organization, $deactivated, $alpha, '2026-11-03 09:00', 3);

    expect(companyDashboardSlot($manager, 'kpis')['trackedSeconds'])->toBe(3 * 3600);
});

test('a member removed from the product manager projects keeps their time tracked there, and leaves without it', function (): void {
    ['organization' => $organization, 'manager' => $manager, 'developer' => $developer, 'alpha' => $alpha] = productManagerWorkspace();
    $idle                                                                                                  = activeMemberOf($organization);
    attachToProject($organization, $alpha, $idle);

    hoursOn($organization, $developer, $alpha, '2026-11-03 09:00', 5);
    DB::table('project_user')->where('project_id', $alpha->id)->whereIn('user_id', [$developer->id, $idle->id])->delete();

    $kpis = companyDashboardSlot($manager, 'kpis');

    expect($kpis['trackedSeconds'])->toBe(5 * 3600)
        ->and($kpis['activeMembers'])->toBe(1);
});

test('a product manager without projects sees an empty dashboard', function (): void {
    ['organization' => $organization, 'developer' => $developer, 'alpha' => $alpha] = productManagerWorkspace();
    $lonely                                                                         = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $lonely->update(['current_organization_id' => $organization->id]);

    hoursOn($organization, $developer, $alpha, '2026-11-03 09:00', 5);

    $kpis = companyDashboardSlot($lonely, 'kpis');

    expect($kpis['trackedSeconds'])->toBe(0)
        ->and($kpis['activeMembers'])->toBe(0)
        ->and(companyDashboardSlot($lonely, 'timeByProject')['rows'])->toBe([]);
});

test('the team filter only offers roles held by managed people', function (): void {
    ['organization' => $organization, 'manager' => $manager, 'gamma' => $gamma] = productManagerWorkspace();
    $admin                                                                      = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    attachToProject($organization, $gamma, $admin);

    actingAs($manager)->get(companyDashboardUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('roles', fn($roles) => collect($roles)->pluck('slug')->all() === [DefaultOrganizationRoles::MEMBER]));
});

test('picking a role outside the product manager scope shows no data', function (): void {
    ['organization' => $organization, 'manager' => $manager, 'developer' => $developer, 'alpha' => $alpha, 'gamma' => $gamma] = productManagerWorkspace();
    $admin                                                                                                                    = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    attachToProject($organization, $gamma, $admin);

    hoursOn($organization, $admin, $gamma, '2026-11-03 09:00', 4);
    hoursOn($organization, $developer, $alpha, '2026-11-03 09:00', 5);

    $outside = companyDashboardSlot($manager, 'kpis', ['role' => DefaultOrganizationRoles::ADMIN]);
    $inside  = companyDashboardSlot($manager, 'kpis', ['role' => DefaultOrganizationRoles::MEMBER]);

    expect($outside['trackedSeconds'])->toBe(0)
        ->and($outside['activeMembers'])->toBe(0)
        ->and($inside['trackedSeconds'])->toBe(5 * 3600)
        ->and($inside['activeMembers'])->toBe(1);
});

test('the previous period comparison only uses managed people on the product manager projects', function (): void {
    ['organization' => $organization, 'manager' => $manager, 'developer' => $developer, 'outsider' => $outsider, 'alpha' => $alpha, 'gamma' => $gamma] = productManagerWorkspace();

    hoursOn($organization, $developer, $alpha, '2026-11-03 09:00', 5);
    hoursOn($organization, $developer, $alpha, '2026-10-02 09:00', 4);
    hoursOn($organization, $developer, $gamma, '2026-10-02 14:00', 4);
    hoursOn($organization, $outsider, $gamma, '2026-10-02 09:00', 10);

    expect(companyDashboardSlot($manager, 'kpis')['trackedChange'])->toBe(['value' => 25, 'direction' => 'up']);
});

test('needs attention only lists managed people with high manual time', function (): void {
    ['organization' => $organization, 'manager' => $manager, 'otherManager' => $otherManager, 'developer' => $developer, 'alpha' => $alpha] = productManagerWorkspace();

    foreach ([$manager, $otherManager, $developer] as $member) {
        manualTimeEntry($organization, $member, $alpha, 28 * 3600);
        manualTimeAdded($organization, $member, $alpha, 12 * 3600);
    }

    $alert = companyDashboardSlot($manager, 'needsAttention', ['period' => 'range', 'start' => '2026-10-19', 'end' => '2026-10-25'])['highManualTime'];

    expect($alert['total'])->toBe(1)
        ->and(collect($alert['people'])->pluck('userId')->all())->toBe([$developer->id]);
});

test('security items only list managed people', function (): void {
    ['organization' => $organization, 'manager' => $manager, 'otherManager' => $otherManager, 'developer' => $developer, 'outsider' => $outsider] = productManagerWorkspace();
    overrideOrganizationPermission($organization, $manager, OrganizationPermission::ViewSecurityEvents, true);

    foreach ([$developer, $otherManager, $outsider] as $member) {
        $organization->run(fn() => SuspiciousActivityEvent::factory()->by($member)->externalDevice()->at(now()->subHour())->create());
    }

    expect(collect(companyDashboardSlot($manager, 'securityItems')['data'])->pluck('userId')->all())->toBe([$developer->id]);
});

test('the monthly average per person only counts time on the product manager projects', function (): void {
    ['organization' => $organization, 'manager' => $manager, 'developer' => $developer, 'alpha' => $alpha, 'gamma' => $gamma] = productManagerWorkspace();

    hoursOn($organization, $developer, $alpha, '2026-11-03 09:00', 5);
    hoursOn($organization, $developer, $gamma, '2026-11-04 09:00', 7);

    expect(companyDashboardSlot($manager, 'kpis')['avgPerPersonMonthSeconds'])->toBe(5 * 3600);
});

function reportsTo(Organization $organization, User $productManager, User $leader): void
{
    DB::table('organization_user')
        ->where('organization_id', $organization->id)
        ->where('user_id', $productManager->id)
        ->update(['reports_to_user_id' => $leader->id]);
}

test('with the reporting line on, a product manager also sees the product managers who report to them and their people', function (): void {
    ['organization' => $organization, 'manager' => $manager, 'otherManager' => $otherManager, 'developer' => $developer, 'outsider' => $outsider, 'alpha' => $alpha, 'gamma' => $gamma] = productManagerWorkspace();
    $reporting                                                                                                                                                                          = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    attachToProject($organization, $gamma, $reporting);
    reportsTo($organization, $reporting, $manager);
    Feature::for($organization)->activate(ProductManagerReportingLine::class);

    hoursOn($organization, $developer, $alpha, '2026-11-03 09:00', 5);
    hoursOn($organization, $otherManager, $alpha, '2026-11-03 09:00', 3);
    hoursOn($organization, $reporting, $gamma, '2026-11-04 09:00', 2);
    hoursOn($organization, $outsider, $gamma, '2026-11-04 09:00', 6);

    $kpis = companyDashboardSlot($manager, 'kpis');

    expect($kpis['trackedSeconds'])->toBe(13 * 3600)
        ->and($kpis['activeMembers'])->toBe(3)
        ->and(collect(companyDashboardSlot($manager, 'timeByProject')['rows'])->pluck('name')->sort()->values()->all())->toBe(['Alpha', 'Gamma']);
});

test('with the reporting line on, needs attention also lists people on the reporting product managers projects', function (): void {
    ['organization' => $organization, 'manager' => $manager, 'developer' => $developer, 'outsider' => $outsider, 'alpha' => $alpha, 'gamma' => $gamma] = productManagerWorkspace();
    $reporting                                                                                                                                         = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    attachToProject($organization, $gamma, $reporting);
    reportsTo($organization, $reporting, $manager);
    Feature::for($organization)->activate(ProductManagerReportingLine::class);

    foreach ([[$developer, $alpha], [$outsider, $gamma]] as [$member, $project]) {
        manualTimeEntry($organization, $member, $project, 28 * 3600);
        manualTimeAdded($organization, $member, $project, 12 * 3600);
    }

    $alert = companyDashboardSlot($manager, 'needsAttention', ['period' => 'range', 'start' => '2026-10-19', 'end' => '2026-10-25'])['highManualTime'];

    expect($alert['total'])->toBe(2)
        ->and(collect($alert['people'])->pluck('userId')->all())->toEqualCanonicalizing([$developer->id, $outsider->id]);
});

test('with the reporting line on, only direct reports are included, not their own reports', function (): void {
    ['organization' => $organization, 'manager' => $manager, 'outsider' => $outsider, 'gamma' => $gamma] = productManagerWorkspace();
    $middle                                                                                              = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $bottom                                                                                              = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    attachToProject($organization, $gamma, $bottom);
    reportsTo($organization, $middle, $manager);
    reportsTo($organization, $bottom, $middle);
    Feature::for($organization)->activate(ProductManagerReportingLine::class);

    hoursOn($organization, $bottom, $gamma, '2026-11-04 09:00', 1);
    hoursOn($organization, $outsider, $gamma, '2026-11-04 09:00', 6);

    $kpis = companyDashboardSlot($manager, 'kpis');

    expect($kpis['trackedSeconds'])->toBe(0)
        ->and($kpis['activeMembers'])->toBe(2);
});

test('the former leader no longer sees the new owner\'s time after an ownership transfer', function (): void {
    Notification::fake();
    ['organization' => $organization, 'owner' => $owner, 'manager' => $manager, 'developer' => $developer, 'alpha' => $alpha, 'gamma' => $gamma] = productManagerWorkspace();
    $candidate                                                                                                                                   = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    attachToProject($organization, $gamma, $candidate);
    reportsTo($organization, $candidate, $manager);
    Feature::for($organization)->activate(ProductManagerReportingLine::class);

    hoursOn($organization, $developer, $alpha, '2026-11-03 09:00', 5);
    hoursOn($organization, $candidate, $gamma, '2026-11-04 09:00', 4);

    expect(collect(companyDashboardSlot($manager, 'timeByProject')['rows'])->pluck('name')->all())->toContain('Gamma');

    actingAs($owner)
        ->put(route('organization.ownership.update', ['organization' => $organization->slug]), [
            'user_id'  => $candidate->id,
            'password' => 'password',
        ])
        ->assertSessionHasNoErrors();

    expect(companyDashboardSlot($manager, 'kpis')['trackedSeconds'])->toBe(5 * 3600)
        ->and(collect(companyDashboardSlot($manager, 'timeByProject')['rows'])->pluck('name')->all())->toBe(['Alpha']);
});

test('with the reporting line off, product managers who report to them and their people stay out', function (): void {
    ['organization' => $organization, 'manager' => $manager, 'developer' => $developer, 'outsider' => $outsider, 'alpha' => $alpha, 'gamma' => $gamma] = productManagerWorkspace();
    $reporting                                                                                                                                         = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    attachToProject($organization, $gamma, $reporting);
    reportsTo($organization, $reporting, $manager);

    hoursOn($organization, $developer, $alpha, '2026-11-03 09:00', 5);
    hoursOn($organization, $reporting, $gamma, '2026-11-04 09:00', 2);
    hoursOn($organization, $outsider, $gamma, '2026-11-04 09:00', 6);

    $kpis = companyDashboardSlot($manager, 'kpis');

    expect($kpis['trackedSeconds'])->toBe(5 * 3600)
        ->and($kpis['activeMembers'])->toBe(1);
});
