<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\SuspiciousActivityEvent;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Carbon;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-13 12:00:00', 'UTC'));
});

/**
 * The props the company dashboard sends the viewer, on the first load and when asked for by name.
 *
 * @return array{page: array<string, mixed>, partial: array<string, mixed>}
 */
function companyDashboardSecurityProps(User $viewer): array
{
    $url  = companyDashboardUrl($viewer->currentOrganization);
    $page = actingAs($viewer)->get($url)->assertOk()->viewData('page');

    /** @var array<string, mixed> $partial */
    $partial = actingAs($viewer)
        ->get($url, [
            'X-Inertia'                   => 'true',
            'X-Inertia-Version'           => $page['version'],
            'X-Inertia-Partial-Component' => 'dashboard/company',
            'X-Inertia-Partial-Data'      => 'securityItems,risk,needsAttention',
        ])
        ->assertOk()
        ->json('props');

    return ['page' => $page, 'partial' => $partial];
}

test('a member without view security events gets no security data on the company dashboard', function (string $role): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $viewer       = activeMemberOf($organization, $role);
    $viewer->update(['current_organization_id' => $organization->id]);
    overrideOrganizationPermission($organization, $viewer, OrganizationPermission::ViewSecurityEvents, false);

    $organization->run(fn() => SuspiciousActivityEvent::factory()->by(activeMemberOf($organization))->externalDevice()->at(now()->subHour())->create());

    ['page' => $page, 'partial' => $partial] = companyDashboardSecurityProps($viewer);

    expect($page['props'])->not->toHaveKeys(['securityItems', 'risk'])
        ->and(array_merge(...array_values($page['deferredProps'] ?? [])))->not->toContain('securityItems', 'risk')
        ->and($partial)->not->toHaveKeys(['securityItems', 'risk'])
        ->and($partial)->toHaveKey('needsAttention');
})->with([
    'product manager' => [DefaultOrganizationRoles::MANAGER],
    'workspace admin' => [DefaultOrganizationRoles::ADMIN],
]);

test('an owner whose role is missing view security events still gets the security data', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    overrideOrganizationPermission($organization, $owner, OrganizationPermission::ViewSecurityEvents, false);

    ['partial' => $partial] = companyDashboardSecurityProps($owner);

    expect($partial)->toHaveKeys(['securityItems', 'risk', 'needsAttention'])
        ->and($partial['risk'])->toHaveKeys(['externalDevices', 'suspiciousCommands', 'suspiciousActivityPatterns']);
});
