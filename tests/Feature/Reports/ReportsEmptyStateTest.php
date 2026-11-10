<?php

declare(strict_types = 1);

use App\Enums\ReportTab;

test('no one matches when the filters exclude everybody, on every tab', function (ReportTab $tab): void {
    ['owner' => $owner, 'project' => $project] = reportsOrganization();

    $props = reportsProps($owner, ['tab' => $tab->value, 'project' => [$project->id]]);

    expect($props['hasPeople'])->toBeFalse();
})->with(ReportTab::cases());

test('the report has people again once the filter is cleared', function (): void {
    ['owner' => $owner, 'project' => $project] = reportsOrganization();

    expect(reportsProps($owner, ['project' => [$project->id]])['hasPeople'])->toBeFalse()
        ->and(reportsProps($owner)['hasPeople'])->toBeTrue();
});

test('a product manager always has themself, so the page is not empty by default', function (): void {
    ['organization' => $organization] = reportsOrganization();

    $manager = reportsMember($organization, 'Lonely Manager', App\Support\DefaultOrganizationRoles::MANAGER);
    $manager->update(['current_organization_id' => $organization->id]);

    expect(reportsProps($manager)['hasPeople'])->toBeTrue();
});
