<?php

declare(strict_types = 1);

use App\Enums\EstimateGroup;
use App\Jobs\ExportEstimatesJob;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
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

function seedExportTasks(): array
{
    $setup = reportsOrganization();

    estimateTask($setup['organization'], $setup['project'], 'CHR-418', 8, 21 * ESTIMATE_HOUR, [
        'name'           => 'Reports filters',
        'sprint_jira_id' => '42',
        'sprint_name'    => 'Sprint 42',
        'epic_key'       => 'CHR-1',
        'epic_name'      => 'Reports',
    ]);
    estimateTask($setup['organization'], $setup['project'], 'CHR-9', 0.5, 1000);
    estimateTask($setup['organization'], $setup['project'], 'CHR-10', null, ESTIMATE_HOUR);

    return $setup;
}

test('grouped by task the export mirrors the table with a total row', function () {
    ['owner' => $owner] = seedExportTasks();

    $response = estimatesExport($owner, ['estimate_group' => 'task']);

    $response->assertOk()
        ->assertDownload('estimates-vs-actuals-task.csv')
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    expect(estimatesExportRows($response))->toBe([
        ['Task', 'Title', 'Project', 'Points', 'Estimated h', 'Tracked h', 'Difference h', 'Accuracy'],
        ['CHR-9', 'CHR-9 title', 'Apollo', '0.5', '1', '0.3', '-0.7', '72% under'],
        ['CHR-418', 'Reports filters', 'Apollo', '8', '16', '21', '5', '31% over'],
        ['Total', '', '', '8.5', '17', '21.3', '4.3', '125% of estimate'],
    ]);
});

test('grouped by sprint the export lists sprints with "No sprint" last', function () {
    ['owner' => $owner] = seedExportTasks();

    $response = estimatesExport($owner, ['estimate_group' => 'sprint']);

    $response->assertDownload('estimates-vs-actuals-sprint.csv');

    expect(estimatesExportRows($response))->toBe([
        ['Sprint', 'Tasks', 'Points', 'Estimated h', 'Tracked h', 'Difference h', 'Accuracy'],
        ['Sprint 42', '1', '8', '16', '21', '5', '31% over'],
        ['No sprint', '1', '0.5', '1', '0.3', '-0.7', '72% under'],
        ['Total', '2', '8.5', '17', '21.3', '4.3', '125% of estimate'],
    ]);
});

test('grouped by epic the export lists epics with "No epic" last', function () {
    ['owner' => $owner] = seedExportTasks();

    $response = estimatesExport($owner, ['estimate_group' => 'epic']);

    $response->assertDownload('estimates-vs-actuals-epic.csv');

    expect(estimatesExportRows($response))->toBe([
        ['Epic', 'Tasks', 'Points', 'Estimated h', 'Tracked h', 'Difference h', 'Accuracy'],
        ['Reports', '1', '8', '16', '21', '5', '31% over'],
        ['No epic', '1', '0.5', '1', '0.3', '-0.7', '72% under'],
        ['Total', '2', '8.5', '17', '21.3', '4.3', '125% of estimate'],
    ]);
});

test('the export rows follow the same order as the table', function (string $group) {
    ['owner' => $owner] = seedExportTasks();

    $labels = array_column(estimatesProps($owner, ['estimate_group' => $group])['rows'], 'label');
    $rows   = estimatesExportRows(estimatesExport($owner, ['estimate_group' => $group]));

    $column = $group === 'task' ? 1 : 0;

    expect(array_column(array_slice($rows, 1, -1), $column))->toBe($labels);
})->with(['sprint', 'epic', 'task']);

test('the export follows the period and filters', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $other = $organization->run(fn() => Project::factory()->create());
    estimateTask($organization, $project, 'APO-1', 1);
    estimateTask($organization, $other, 'OTH-1', 1);
    estimateTask($organization, $project, 'OLD-1', 1, attributes: ['completed_at' => CarbonImmutable::parse('2026-10-01', 'UTC')]);

    $rows = estimatesExportRows(estimatesExport($owner, ['estimate_group' => 'task', 'project' => [$project->id]]));

    expect(array_column($rows, 0))->toBe(['Task', 'APO-1', 'Total']);
});

test('text that a spreadsheet would run as a formula is neutralised', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    estimateTask($organization, $project, 'CHR-1', 1, attributes: [
        'name'           => '=HYPERLINK("http://evil")',
        'sprint_jira_id' => '1',
        'sprint_name'    => '+Sprint',
        'epic_key'       => 'CHR-0',
        'epic_name'      => '@Epic',
    ]);

    expect(estimatesExportRows(estimatesExport($owner, ['estimate_group' => 'task']))[1][1])->toBe('\'=HYPERLINK("http://evil")')
        ->and(estimatesExportRows(estimatesExport($owner, ['estimate_group' => 'sprint']))[1][0])->toBe('\'+Sprint')
        ->and(estimatesExportRows(estimatesExport($owner, ['estimate_group' => 'epic']))[1][0])->toBe('\'@Epic');
});

test('an export above the download limit is refused', function () {
    ['owner' => $owner] = seedExportTasks();

    config(['reports.estimates_export.sync_limit' => 1]);

    estimatesExport($owner, ['estimate_group' => 'task'])->assertUnprocessable();
});

test('queuing an export dispatches the job and confirms by toast', function () {
    Queue::fake();

    ['owner' => $owner] = seedExportTasks();

    actingAs($owner)
        ->from(reportsUrl($owner->currentOrganization, ['tab' => 'estimates']))
        ->post(route('reports.estimates.export.queue', ['organization' => $owner->currentOrganization->slug]), ['estimate_group' => 'epic'])
        ->assertRedirect(reportsUrl($owner->currentOrganization, ['tab' => 'estimates']))
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', "We're preparing your export. You'll receive it by email at {$owner->email}.");

    Queue::assertPushed(ExportEstimatesJob::class, fn(ExportEstimatesJob $job) => $job->group === EstimateGroup::Epic && $job->user->is($owner));
});

test('someone who cannot view reports cannot export the estimates', function () {
    Queue::fake();

    ['organization' => $organization] = reportsOrganization();

    $member = activeMemberOf($organization);
    $member->update(['current_organization_id' => $organization->id]);

    estimatesExport($member)->assertForbidden();

    actingAs($member)
        ->post(route('reports.estimates.export.queue', ['organization' => $organization->slug]))
        ->assertForbidden();

    Queue::assertNotPushed(ExportEstimatesJob::class);
});

test('the estimates exports are throttled', function (string $route) {
    expect(app('router')->getRoutes()->getByName($route)->gatherMiddleware())->toContain('throttle:10,1');
})->with(['reports.estimates.export', 'reports.estimates.export.queue']);
