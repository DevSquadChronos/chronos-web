<?php

declare(strict_types = 1);

use App\Actions\Jira\GetProjectJiraStatus;
use App\Enums\JiraSyncStatus;
use App\Models\JiraConnection;
use App\Models\ProjectJiraLink;
use App\Models\User;

test('it includes board and sync info when a link exists', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () {
        $connection = JiraConnection::factory()->make();
        $link       = ProjectJiraLink::factory()->make([
            'jira_board_id'     => '1785',
            'jira_board_name'   => 'HSP board',
            'sync_status'       => JiraSyncStatus::Completed->value,
            'last_sync_summary' => ['imported' => 2, 'skipped' => 1],
            'last_sync_error'   => null,
        ]);

        $status = new GetProjectJiraStatus()->handle($connection, $link);

        expect($status['board'])->toBe(['id' => '1785', 'name' => 'HSP board'])
            ->and($status['sync']['status'])->toBe('completed')
            ->and($status['sync']['summary'])->toBe(['imported' => 2, 'skipped' => 1]);
    });
});

test('board and sync are null without a link', function () {
    $status = new GetProjectJiraStatus()->handle(null, null);

    expect($status['board'])->toBeNull()
        ->and($status['sync'])->toBeNull();
});
