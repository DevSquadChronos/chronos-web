<?php

declare(strict_types = 1);

use App\Actions\Jira\SyncJiraProjects;
use App\Enums\JiraSyncStatus;
use App\Enums\QueuePriority;
use App\Jobs\SyncJiraProjectsJob;
use App\Models\JiraConnection;
use App\Models\Organization;
use Illuminate\Support\Facades\Queue;

test('the job runs on the long timeout queue with its own retry window', function (): void {
    Queue::fake();

    $organization = Organization::factory()->create();

    SyncJiraProjectsJob::dispatch($organization, 1);

    Queue::assertPushedOn(QueuePriority::LongTimeout->value, SyncJiraProjectsJob::class, fn(SyncJiraProjectsJob $job) => $job->connection === 'redis-long-timeout' && $job->timeout === 300);
});

test('the job syncs its connection', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function () use ($organization): void {
        $connection = JiraConnection::factory()->syncing()->create();

        $sync = Mockery::mock(SyncJiraProjects::class);
        $sync->expects('handle')->withArgs(fn(JiraConnection $synced) => $synced->is($connection));

        new SyncJiraProjectsJob($organization, $connection->id)->handle($sync);
    });
});

test('the job does nothing once the connection is gone', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function () use ($organization): void {
        $sync = Mockery::mock(SyncJiraProjects::class);
        $sync->expects('handle')->never();

        new SyncJiraProjectsJob($organization, 999)->handle($sync);
    });
});

test('a job that fails marks the sync failed outside tenancy', function (): void {
    $organization = Organization::factory()->create();
    $connection   = $organization->run(fn() => JiraConnection::factory()->syncing()->create());

    expect(tenant())->toBeNull();

    new SyncJiraProjectsJob($organization, $connection->id)->failed(new RuntimeException('boom'));

    $organization->run(function () use ($connection): void {
        $connection->refresh();

        expect($connection->sync_status)->toBe(JiraSyncStatus::Failed)
            ->and($connection->last_sync_error)->toBe('The sync failed unexpectedly. Please try again.');
    });
});
