<?php

declare(strict_types = 1);

use App\Actions\Jira\ListJiraBoards;
use App\Models\JiraConnection;
use App\Models\ProjectJiraLink;
use App\Models\User;
use App\Services\Jira\Data\JiraBoard;
use App\Services\Jira\Exceptions\JiraConnectionFailed;
use Illuminate\Support\Facades\Http;

test('it returns the boards for the linked Jira project', function () {
    Http::fake([
        '*/rest/agile/1.0/board*' => Http::response([
            'values' => [
                ['id' => 1785, 'name' => 'HSP board'],
            ],
        ]),
    ]);

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () use ($owner) {
        $connection = JiraConnection::factory()->create(['site_url' => 'https://acme.atlassian.net', 'connected_by_user_id' => $owner->id]);
        $link       = ProjectJiraLink::factory()->create(['jira_project_key' => 'CHR', 'jira_connection_id' => $connection->id]);

        $boards = app(ListJiraBoards::class)->handle($connection, $link);

        expect($boards)->toEqual([new JiraBoard(id: '1785', name: 'HSP board')]);

        Http::assertSent(fn($request) => $request->url() === 'https://acme.atlassian.net/rest/agile/1.0/board?projectKeyOrId=CHR');
    });
});

test('it throws when the boards request fails', function () {
    Http::fake(['*/rest/agile/1.0/board*' => Http::response([], 500)]);

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () use ($owner) {
        $connection = JiraConnection::factory()->create(['site_url' => 'https://acme.atlassian.net', 'connected_by_user_id' => $owner->id]);
        $link       = ProjectJiraLink::factory()->create(['jira_project_key' => 'CHR', 'jira_connection_id' => $connection->id]);

        expect(fn() => app(ListJiraBoards::class)->handle($connection, $link))
            ->toThrow(JiraConnectionFailed::class);
    });
});
