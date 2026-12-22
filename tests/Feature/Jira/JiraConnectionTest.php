<?php

declare(strict_types = 1);

use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\JiraTask;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;

test('a stale running sync is one still running after 600 seconds', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $idle    = JiraConnection::factory()->create();
        $running = JiraConnection::factory()->syncing()->make();

        expect($idle->hasStaleRunningSync())->toBeFalse();

        $running->updated_at = now()->subSeconds(599);
        expect($running->hasStaleRunningSync())->toBeFalse();

        $running->updated_at = now()->subSeconds(601);
        expect($running->hasStaleRunningSync())->toBeTrue();
    });
});

test('deleting a connection removes its projects and tasks', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $connection = JiraConnection::factory()->create();
        $project    = JiraProject::factory()->for($connection)->create();
        JiraTask::factory()->for($project)->count(2)->create();

        $connection->delete();

        expect(JiraProject::query()->count())->toBe(0)
            ->and(JiraTask::query()->count())->toBe(0);
    });
});

test('tokens are stored encrypted and never serialized', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $connection = JiraConnection::factory()->create([
            'access_token'  => 'plain-access',
            'refresh_token' => 'plain-refresh',
        ]);

        $raw = DB::table('jira_connections')->where('id', $connection->id)->first();

        expect($raw->access_token)->not->toBe('plain-access')
            ->and($raw->refresh_token)->not->toBe('plain-refresh')
            ->and($connection->fresh()->access_token)->toBe('plain-access')
            ->and($connection->toArray())->not->toHaveKeys(['access_token', 'refresh_token']);
    });
});

test('a running sync that was never stamped is stale', function (): void {
    Organization::factory()->create()->run(function (): void {
        $connection             = JiraConnection::factory()->syncing()->create();
        $connection->updated_at = null;

        expect($connection->hasStaleRunningSync())->toBeTrue();
    });
});
