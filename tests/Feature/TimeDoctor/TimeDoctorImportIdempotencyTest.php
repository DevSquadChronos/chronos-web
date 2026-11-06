<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(fn() => setUpTimeDoctorImport());

/** @return array{users: list<array<string, mixed>>, projects: list<array<string, mixed>>, tasks: list<array<string, mixed>>} */
function idempotencyCompany(string $projectName = 'Site', string $taskName = 'Login'): array
{
    return [
        'users'    => [tdUserRow('u1', 'ana@example.com', 'Ana')],
        'projects' => [tdProjectRow('p1', $projectName)],
        'tasks'    => [tdTaskRow('t1', 'p1', $taskName)],
    ];
}

test('a second import over the same data creates nothing', function () {
    [$organization, $owner, $connection] = connectedTimeDoctorOrganization();
    fakeTimeDoctorCompany(idempotencyCompany());

    runTimeDoctorImport($organization, $owner);

    $counts = fn() => [
        User::query()->count(),
        DB::table('organization_user')->count(),
        $organization->run(fn() => Project::query()->count()),
        $organization->run(fn() => Task::query()->count()),
    ];
    $before = $counts();

    $organization->run(fn() => $connection->update(['email' => 'a@b.com', 'password' => 'secret', 'status' => 'connected']));

    $second = runTimeDoctorImport($organization, $owner);

    expect($counts())->toBe($before);

    foreach (['users', 'projects', 'tasks'] as $entity) {
        expect($second->summary[$entity]['created'])->toBe(0)
            ->and($second->summary[$entity]['updated'])->toBe(0);
    }
});

test('renamed projects and tasks are updated in place', function () {
    [$organization, $owner, $connection] = connectedTimeDoctorOrganization();
    fakeTimeDoctorCompany(idempotencyCompany());

    runTimeDoctorImport($organization, $owner);
    $projectId = $organization->run(fn() => Project::query()->value('id'));
    $taskId    = $organization->run(fn() => Task::query()->value('id'));

    $organization->run(fn() => $connection->update(['email' => 'a@b.com', 'password' => 'secret', 'status' => 'connected']));
    fakeTimeDoctorCompany(idempotencyCompany('Site v2', 'Login v2'));

    $second = runTimeDoctorImport($organization, $owner);

    expect($organization->run(fn() => Project::query()->sole()->only(['id', 'name'])))->toBe(['id' => $projectId, 'name' => 'Site v2'])
        ->and($organization->run(fn() => Task::query()->sole()->only(['id', 'title'])))->toBe(['id' => $taskId, 'title' => 'Login v2'])
        ->and($second->summary['projects'])->toEqual(['created' => 0, 'updated' => 1, 'skipped' => 0, 'failed' => 0])
        ->and($second->summary['tasks'])->toEqual(['created' => 0, 'updated' => 1, 'skipped' => 0, 'failed' => 0])
        ->and($second->summary['users']['created'])->toBe(0);
});
