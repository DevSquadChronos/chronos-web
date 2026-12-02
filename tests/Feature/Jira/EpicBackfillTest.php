<?php

declare(strict_types = 1);

use App\Models\JiraTask;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;

test('the migration marks issues other issues name as their epic, inside the same organization only', function (): void {
    $other = Organization::factory()->create();

    $other->run(fn() => JiraTask::factory()->create(['key' => 'WEB-100']));

    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $story = JiraTask::factory()->create(['key' => 'WEB-1', 'epic_key' => 'WEB-100', 'epic_name' => 'Reports']);

        JiraTask::factory()->for($story->jiraProject)->create(['key' => 'WEB-100']);
        JiraTask::factory()->for($story->jiraProject)->create(['key' => 'WEB-2']);
    });

    $migration = require database_path('migrations/2026_12_02_122452_add_sprint_state_and_epic_columns_to_jira_tasks_table.php');

    // The columns already exist in the test database: run only the backfill statement the migration ends with.
    DB::table('jira_tasks')->update(['is_epic' => false]);
    $migration->backfillEpics();

    $isEpic = fn(Organization $organization, string $key): bool => JiraTask::query()
        ->withoutGlobalScopes()
        ->where('organization_id', $organization->id)
        ->where('key', $key)
        ->firstOrFail()
        ->is_epic;

    expect($isEpic($organization, 'WEB-100'))->toBeTrue()
        ->and($isEpic($organization, 'WEB-1'))->toBeFalse()
        ->and($isEpic($organization, 'WEB-2'))->toBeFalse()
        ->and($isEpic($other, 'WEB-100'))->toBeFalse();
});
