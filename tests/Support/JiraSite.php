<?php

declare(strict_types = 1);

use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** @return array{id: string, key: string, name: string} */
function jiraProjectPayload(string $id, string $key, string $name): array
{
    return ['id' => $id, 'key' => $key, 'name' => $name];
}

/** @return array<string, mixed> */
function jiraIssuePayload(string $id, string $key, string $summary, string $projectId, array $estimate = []): array
{
    return ['id' => $id, 'key' => $key, 'fields' => ['summary' => $summary, 'project' => ['id' => $projectId], ...$estimate]];
}

/** @return array<string, mixed> */
function jiraSprintPayload(int $id, string $state, ?string $startDate, ?string $endDate = null): array
{
    return ['id' => $id, 'name' => "Sprint {$id}", 'state' => $state, 'startDate' => $startDate, 'endDate' => $endDate];
}

/**
 * @param  list<array{id: string, key: string, name: string}>  $projects
 * @param  list<array<string, mixed>>  $issues
 * @param  list<string>  $doneIssueIds
 * @param  array<string, array<string, mixed>>  $sprints  the sprints Jira still lists, by id, for the lookup of a sprint no fetched issue carries
 */
function fakeJiraSite(array $projects, array $issues, ?Closure $beforeLastIssuesPage = null, array $doneIssueIds = [], array $sprints = []): void
{
    $projectIds    = array_column($projects, 'id');
    $lastProjectId = end($projectIds);

    Http::fake([
        'api.atlassian.com/ex/jira/*/rest/api/3/project/search*' => function (Request $request) use ($projects) {
            $startAt = (int) $request->data()['startAt'];

            return Http::response(['values' => array_slice($projects, $startAt, 1), 'isLast' => $startAt + 1 >= count($projects)]);
        },
        'api.atlassian.com/ex/jira/*/rest/api/3/field' => Http::response([
            ['id' => 'summary', 'name' => 'Summary', 'schema' => ['system' => 'summary']],
            ['id' => 'customfield_10016', 'name' => 'Story point estimate', 'schema' => ['custom' => 'com.pyxis.greenhopper.jira:jsw-story-points']],
            ['id' => 'customfield_10026', 'name' => 'Story Points', 'schema' => ['custom' => 'com.atlassian.jira.plugin.system.customfieldtypes:float']],
            ['id' => 'customfield_10020', 'name' => 'Sprint', 'schema' => ['custom' => 'com.pyxis.greenhopper.jira:gh-sprint']],
        ]),
        'api.atlassian.com/ex/jira/*/rest/api/3/search/jql*' => function (Request $request) use ($issues, $lastProjectId, $beforeLastIssuesPage, $doneIssueIds, $sprints) {
            if (preg_match('/^sprint = (\d+)$/', $request->data()['jql'], $matches) === 1) {
                $sprint = $sprints[$matches[1]] ?? null;

                return Http::response(['issues' => $sprint === null ? [] : [['id' => '1', 'key' => 'X-1', 'fields' => ['customfield_10020' => [$sprint]]]], 'isLast' => true]);
            }

            if (preg_match('/^id in \(([\d,]+)\) AND statusCategory = Done$/', $request->data()['jql'], $matches) === 1) {
                $doneIssueIdsInChunk = array_values(array_intersect(explode(',', $matches[1]), $doneIssueIds));

                return Http::response(['issues' => array_map(fn(string $id) => ['id' => $id], $doneIssueIdsInChunk), 'isLast' => true]);
            }

            preg_match('/^project = (\d+) AND \(statusCategory != Done OR statusCategoryChangedDate >= "\d{4}-\d{2}-\d{2}"\)$/', $request->data()['jql'], $matches);

            $projectIssues = array_values(array_filter($issues, fn(array $issue) => $issue['fields']['project']['id'] === $matches[1]));
            $offset        = (int) ($request->data()['nextPageToken'] ?? 0);
            $next          = $offset + 2 < count($projectIssues) ? (string) ($offset + 2) : null;

            if ($next === null && $matches[1] === $lastProjectId && $beforeLastIssuesPage instanceof Closure) {
                $beforeLastIssuesPage();
            }

            return Http::response(array_filter([
                'issues'        => array_slice($projectIssues, $offset, 2),
                'nextPageToken' => $next,
                'isLast'        => $next === null,
            ], fn($value) => $value !== null));
        },
    ]);
}

function isDoneLookup(Request $request): bool
{
    return str_contains($request->url(), '/search/jql') && str_ends_with($request->data()['jql'], 'AND statusCategory = Done');
}

/**
 * Inside the current organization: links a Jira project of its (created on demand) synced connection to the project.
 *
 * @param  array<string, mixed>  $attributes
 */
function linkedJiraProjectOf(Project $project, array $attributes = []): JiraProject
{
    $connection = JiraConnection::query()->first() ?? JiraConnection::factory()->synced()->create();

    return JiraProject::factory()->for($connection)->linkedTo($project)->create($attributes);
}

/**
 * @return array{owner: User, organization: Organization, project: Project, connection: JiraConnection}
 */
function organizationWithLinkedJiraProject(): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    [$project, $connection] = $organization->run(function (): array {
        $project = Project::factory()->create();
        linkedJiraProjectOf($project);

        return [$project, JiraConnection::query()->sole()];
    });

    return ['owner' => $owner, 'organization' => $organization, 'project' => $project, 'connection' => $connection];
}
