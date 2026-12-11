<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

test('a member without view security events is not offered the suspicious activity tab and cannot open it', function (string $role): void {
    ['organization' => $organization] = reportsOrganization();
    $viewer                           = reportsMember($organization, 'Viewer', $role);
    $viewer->update(['current_organization_id' => $organization->id]);
    overrideOrganizationPermission($organization, $viewer, OrganizationPermission::ViewSecurityEvents, false);

    expect(array_column(reportsProps($viewer)['tabs'], 'value'))->not->toContain('suspicious-activity');

    actingAs($viewer)
        ->get(reportsUrl($organization, ['tab' => 'suspicious-activity']))
        ->assertForbidden();
})->with([
    'product manager' => [DefaultOrganizationRoles::MANAGER],
    'workspace admin' => [DefaultOrganizationRoles::ADMIN],
]);

test('an owner whose role is missing view security events still opens the suspicious activity tab', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();
    overrideOrganizationPermission($organization, $owner, OrganizationPermission::ViewSecurityEvents, false);

    expect(array_column(reportsProps($owner)['tabs'], 'value'))->toContain('suspicious-activity');

    actingAs($owner)
        ->get(reportsUrl($organization, ['tab' => 'suspicious-activity']))
        ->assertOk();
});
