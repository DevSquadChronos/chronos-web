<?php

declare(strict_types = 1);

use App\Actions\Jira\FindActiveSprint;
use App\Models\JiraConnection;
use App\Models\ProjectJiraLink;
use App\Models\User;
use App\Services\Jira\Data\JiraSprint;
use App\Services\Jira\Exceptions\JiraSprintImportFailed;
use Illuminate\Support\Facades\Http;

test('it returns the first active sprint on the board', function () {
    Http::fake([
        '*/rest/agile/1.0/board/*/sprint*' => Http::response([
            'values' => [
                ['id' => 16815, 'name' => 'HSP Sprint 1', 'state' => 'active'],
            ],
        ]),
    ]);

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () use ($owner) {
        $connection = JiraConnection::factory()->create(['site_url' => 'https://acme.atlassian.net', 'connected_by_user_id' => $owner->id]);
        $link       = ProjectJiraLink::factory()->create(['jira_board_id' => '1785', 'jira_connection_id' => $connection->id]);

        $sprint = app(FindActiveSprint::class)->handle($connection, $link);

        expect($sprint)->toEqual(new JiraSprint(id: 16815, name: 'HSP Sprint 1'));
    });
});

test('it throws noActiveSprint when the board has no active sprint', function () {
    Http::fake(['*/rest/agile/1.0/board/*/sprint*' => Http::response(['values' => []])]);

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () use ($owner) {
        $connection = JiraConnection::factory()->create(['connected_by_user_id' => $owner->id]);
        $link       = ProjectJiraLink::factory()->create(['jira_board_id' => '1785', 'jira_connection_id' => $connection->id]);

        expect(fn() => app(FindActiveSprint::class)->handle($connection, $link))
            ->toThrow(JiraSprintImportFailed::class, 'No active sprint was found on the selected board.');
    });
});

test('it throws invalidCredentials when Jira rejects the stored token', function () {
    Http::fake(['*/rest/agile/1.0/board/*/sprint*' => Http::response([], 401)]);

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () use ($owner) {
        $connection = JiraConnection::factory()->create(['connected_by_user_id' => $owner->id]);
        $link       = ProjectJiraLink::factory()->create(['jira_board_id' => '1785', 'jira_connection_id' => $connection->id]);

        expect(fn() => app(FindActiveSprint::class)->handle($connection, $link))
            ->toThrow(JiraSprintImportFailed::class, 'Jira rejected the stored credentials. Reconnect your Jira account and try again.');
    });
});

test('it throws invalidCredentials when Jira returns forbidden', function () {
    Http::fake(['*/rest/agile/1.0/board/*/sprint*' => Http::response([], 403)]);

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () use ($owner) {
        $connection = JiraConnection::factory()->create(['connected_by_user_id' => $owner->id]);
        $link       = ProjectJiraLink::factory()->create(['jira_board_id' => '1785', 'jira_connection_id' => $connection->id]);

        expect(fn() => app(FindActiveSprint::class)->handle($connection, $link))
            ->toThrow(JiraSprintImportFailed::class, 'Jira rejected the stored credentials. Reconnect your Jira account and try again.');
    });
});
