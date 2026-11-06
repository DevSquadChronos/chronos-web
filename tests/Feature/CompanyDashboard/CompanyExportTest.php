<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-11-05 12:00:00', 'UTC'));
});

/** @return list<list<string>> */
function companyExportRows(User $owner, array $query = []): array
{
    $response = actingAs($owner)->get(companyDashboardExportUrl($owner->currentOrganization, $query))->assertOk();

    return array_map(fn(string $line) => str_getcsv($line, escape: ''), array_filter(explode("\n", $response->streamedContent())));
}

test('the export is a CSV named after the period and team, with the same figures as the dashboard', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $project      = $organization->run(fn() => Project::factory()->create(['name' => '=HYPERLINK("x")']));

    userDashboardEntry($organization, $manager, CarbonImmutable::parse('2026-11-03 09:00', 'UTC'), 2 * 3600 + 30 * 60, ['project_id' => $project->id]);

    actingAs($owner)->get(companyDashboardExportUrl($organization, ['role' => DefaultOrganizationRoles::MANAGER]))
        ->assertOk()
        ->assertDownload('chronos-company-2026-11-01-2026-11-05-manager.csv');

    $rows = collect(companyExportRows($owner, ['role' => DefaultOrganizationRoles::MANAGER]));

    expect($rows->first())->toBe(['Section', 'Metric', 'Team', 'Value', 'Change vs previous period'])
        ->and($rows->firstWhere(1, 'Tracked hours')[3])->toBe('2:30')
        ->and($rows->firstWhere(0, 'Time by project')[1])->toBe('\'=HYPERLINK("x")')
        ->and($rows->firstWhere(1, 'Suspicious commands')[3])->toBe('Not available yet')
        ->and($rows->firstWhere(1, 'Meetings')[3])->toBe('Not available yet');
});
