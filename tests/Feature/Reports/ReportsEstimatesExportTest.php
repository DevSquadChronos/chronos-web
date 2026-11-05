<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;

function estimatesExport(User $viewer, array $query = []): TestResponse
{
    return actingAs($viewer)->get(route('reports.estimates.export', ['organization' => $viewer->currentOrganization->slug, ...$query]));
}

function estimatesExportRows(TestResponse $response): array
{
    $stream = fopen('php://memory', 'r+');
    fwrite($stream, $response->streamedContent());
    rewind($stream);

    $rows = [];

    while (($row = fgetcsv($stream, null, ',', '"', '')) !== false) {
        $rows[] = $row;
    }

    fclose($stream);

    return $rows;
}

test('the export lists one row per pointed task with decimal hours whatever the grouping', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    estimateTask($organization, $project, 'CHR-418', 8, 21 * ESTIMATE_HOUR, [
        'name'           => 'Reports filters',
        'sprint_jira_id' => '42',
        'sprint_name'    => 'Sprint 42',
        'epic_key'       => 'CHR-1',
        'epic_name'      => 'Reports',
    ]);
    estimateTask($organization, $project, 'CHR-9', 0.5, 1000);
    estimateTask($organization, $project, 'CHR-10', null, ESTIMATE_HOUR);

    $response = estimatesExport($owner, ['estimate_group' => 'sprint']);

    $response->assertOk()
        ->assertDownload('estimates-vs-actuals.csv')
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    expect(estimatesExportRows($response))->toBe([
        ['Task', 'Title', 'Sprint', 'Epic', 'Points', 'Estimated h', 'Tracked h'],
        ['CHR-9', 'CHR-9 title', '', '', '0.5', '1', '0.3'],
        ['CHR-418', 'Reports filters', 'Sprint 42', 'Reports', '8', '16', '21'],
    ]);
});

test('the export follows the period and filters', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $other = $organization->run(fn() => Project::factory()->create());
    estimateTask($organization, $project, 'APO-1', 1);
    estimateTask($organization, $other, 'OTH-1', 1);
    estimateTask($organization, $project, 'OLD-1', 1, attributes: ['completed_at' => CarbonImmutable::parse('2026-10-01', 'UTC')]);

    expect(array_column(estimatesExportRows(estimatesExport($owner, ['project' => [$project->id]])), 0))->toBe(['Task', 'APO-1']);
});

test('text that a spreadsheet would run as a formula is neutralised', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    estimateTask($organization, $project, 'CHR-1', 1, attributes: ['name' => '=HYPERLINK("http://evil")', 'sprint_name' => '+Sprint']);

    expect(estimatesExportRows(estimatesExport($owner))[1])->toBe(['CHR-1', '\'=HYPERLINK("http://evil")', '\'+Sprint', '', '1', '2', '0']);
});

test('someone who cannot view reports cannot export the estimates', function () {
    ['organization' => $organization] = reportsOrganization();

    $member = activeMemberOf($organization);
    $member->update(['current_organization_id' => $organization->id]);

    estimatesExport($member)->assertForbidden();
});

test('the estimates export is throttled', function () {
    expect(app('router')->getRoutes()->getByName('reports.estimates.export')->gatherMiddleware())->toContain('throttle:10,1');
});
