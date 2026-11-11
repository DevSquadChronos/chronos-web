<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    config(['queue.connections.redis-long-timeout' => ['driver' => 'sync']]);

    Notification::fake();
    Mail::fake();
});

/** Replaces any earlier fake: the first matching stub wins, so a re-fake with new names needs a fresh factory. */
function fakeIdempotencyCompany(string $projectName = 'Site', string $taskName = 'Login'): void
{
    Http::swap(new Factory());
    Http::preventStrayRequests();
    Http::fake([
        'td.test/api/1.0/login*' => Http::response(['data' => ['token' => 'fresh-token', 'expiresAt' => now()->addDay()->toIso8601String()]]),
        'td.test/api/1.0/users*' => Http::response(['data' => [
            ['id' => 'u1', 'email' => 'ana@example.com', 'name' => 'Ana', 'active' => true, 'deletedAt' => null],
        ]]),
        'td.test/api/1.0/projects*' => fn(Request $request) => Http::response(['data' => str_contains($request->url(), 'deleted=true')
            ? []
            : [['id' => 'p1', 'name' => $projectName, 'slug' => 'slug-p1', 'archived' => false]]]),
        'td.test/api/1.0/tasks*' => Http::response(['data' => [
            ['id' => 't1', 'project' => ['id' => 'p1'], 'name' => $taskName, 'status' => 'active', 'active' => true, 'deletedAt' => null, 'modifiedAt' => '2020-01-01T00:00:00Z'],
        ]]),
        'td.test/api/1.0/activity/worklog*' => Http::response(['data' => [[]]]),
    ]);
}

test('a second import over the same data creates nothing', function (): void {
    [$organization, $owner, $connection] = $this->connectedTimeDoctorOrganization();
    fakeIdempotencyCompany();

    $this->runTimeDoctorImport($organization, $owner);

    $counts = fn() => [
        User::query()->count(),
        DB::table('organization_user')->count(),
        $organization->run(fn() => Project::query()->count()),
        $organization->run(fn() => Task::query()->count()),
    ];
    $before = $counts();

    $organization->run(fn() => $connection->update(['email' => 'a@b.com', 'password' => 'secret', 'status' => 'connected']));

    $second = $this->runTimeDoctorImport($organization, $owner);

    expect($counts())->toBe($before);

    foreach (['users', 'projects', 'tasks'] as $entity) {
        expect($second->summary[$entity]['created'])->toBe(0)
            ->and($second->summary[$entity]['updated'])->toBe(0);
    }
});

test('renamed projects and tasks are updated in place', function (): void {
    [$organization, $owner, $connection] = $this->connectedTimeDoctorOrganization();
    fakeIdempotencyCompany();

    $this->runTimeDoctorImport($organization, $owner);
    $projectId = $organization->run(fn() => Project::query()->value('id'));
    $taskId    = $organization->run(fn() => Task::query()->value('id'));

    $organization->run(fn() => $connection->update(['email' => 'a@b.com', 'password' => 'secret', 'status' => 'connected']));
    fakeIdempotencyCompany('Site v2', 'Login v2');

    $second = $this->runTimeDoctorImport($organization, $owner);

    expect($organization->run(fn() => Project::query()->sole()->only(['id', 'name'])))->toBe(['id' => $projectId, 'name' => 'Site v2'])
        ->and($organization->run(fn() => Task::query()->sole()->only(['id', 'title'])))->toBe(['id' => $taskId, 'title' => 'Login v2'])
        ->and($second->summary['projects'])->toEqual(['created' => 0, 'updated' => 1, 'skipped' => 0, 'failed' => 0])
        ->and($second->summary['tasks'])->toEqual(['created' => 0, 'updated' => 1, 'skipped' => 0, 'failed' => 0])
        ->and($second->summary['users']['created'])->toBe(0);
});
