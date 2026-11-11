<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\Task;
use App\Models\TimeDoctorImportItem;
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

test('two organizations import only their own company', function (): void {
    [$organizationA, $ownerA] = $this->connectedTimeDoctorOrganization('coA');
    [$organizationB, $ownerB] = $this->connectedTimeDoctorOrganization('coB');

    Http::fake([
        'td.test/api/1.0/login*'             => Http::response(['data' => ['token' => 'fresh-token', 'expiresAt' => now()->addDay()->toIso8601String()]]),
        'td.test/api/1.0/users?company=coA*' => Http::response(['data' => [
            ['id' => 'u1', 'email' => 'a@example.com', 'name' => 'A', 'active' => true, 'deletedAt' => null],
            ['id' => 'u2', 'email' => null, 'name' => 'No mail', 'active' => true, 'deletedAt' => null],
        ]]),
        'td.test/api/1.0/users?company=coB*' => Http::response(['data' => [
            ['id' => 'u1', 'email' => 'b@example.com', 'name' => 'B', 'active' => true, 'deletedAt' => null],
        ]]),
        'td.test/api/1.0/projects?company=coA*' => fn(Request $request) => Http::response(['data' => str_contains($request->url(), 'deleted=true')
            ? []
            : [['id' => 'p1', 'name' => 'Alpha', 'slug' => 'slug-p1', 'archived' => false]]]),
        'td.test/api/1.0/projects?company=coB*' => fn(Request $request) => Http::response(['data' => str_contains($request->url(), 'deleted=true')
            ? []
            : [['id' => 'p1', 'name' => 'Beta', 'slug' => 'slug-p1', 'archived' => false]]]),
        'td.test/api/1.0/tasks?company=coA*' => Http::response(['data' => [
            ['id' => 't1', 'project' => ['id' => 'p1'], 'name' => 'Alpha task', 'status' => 'active', 'active' => true, 'deletedAt' => null, 'modifiedAt' => '2020-01-01T00:00:00Z'],
        ]]),
        'td.test/api/1.0/tasks?company=coB*' => Http::response(['data' => [
            ['id' => 't1', 'project' => ['id' => 'p1'], 'name' => 'Beta task', 'status' => 'active', 'active' => true, 'deletedAt' => null, 'modifiedAt' => '2020-01-01T00:00:00Z'],
        ]]),
        'td.test/api/1.0/activity/worklog*' => Http::response(['data' => [[]]]),
    ]);

    $this->runTimeDoctorImport($organizationA, $ownerA);
    $this->runTimeDoctorImport($organizationB, $ownerB);

    foreach ([[$organizationA, 'Alpha', 'Alpha task', 'a@example.com', 1], [$organizationB, 'Beta', 'Beta task', 'b@example.com', 0]] as [$organization, $project, $task, $email, $itemCount]) {
        expect($organization->run(fn() => Project::query()->pluck('name')->all()))->toBe([$project])
            ->and($organization->run(fn() => Task::query()->pluck('title')->all()))->toBe([$task])
            ->and($organization->run(fn() => TimeDoctorImportItem::query()->count()))->toBe($itemCount)
            ->and(DB::table('organization_user')
                ->join('users', 'users.id', '=', 'organization_user.user_id')
                ->where('organization_id', $organization->id)
                ->whereNotNull('time_doctor_id')
                ->pluck('users.email')->all())->toBe([$email]);
    }
});

test('two organizations import only their own worklogs, adjustments and memberships', function (): void {
    $this->travelTo('2026-11-10 12:00:00');

    [$organizationA, $ownerA] = $this->connectedTimeDoctorOrganization('coA');
    [$organizationB, $ownerB] = $this->connectedTimeDoctorOrganization('coB');

    Http::fake([
        'td.test/api/1.0/login*'             => Http::response(['data' => ['token' => 'fresh-token', 'expiresAt' => now()->addDay()->toIso8601String()]]),
        'td.test/api/1.0/users?company=coA*' => Http::response(['data' => [
            ['id' => 'u1', 'email' => 'a@example.com', 'name' => 'A', 'active' => true, 'deletedAt' => null],
        ]]),
        'td.test/api/1.0/users?company=coB*' => Http::response(['data' => [
            ['id' => 'u1', 'email' => 'b@example.com', 'name' => 'B', 'active' => true, 'deletedAt' => null],
        ]]),
        'td.test/api/1.0/projects?company=coA*' => fn(Request $request) => Http::response(['data' => str_contains($request->url(), 'deleted=true')
            ? []
            : [['id' => 'p1', 'name' => 'Alpha', 'slug' => 'slug-p1', 'archived' => false]]]),
        'td.test/api/1.0/projects?company=coB*' => fn(Request $request) => Http::response(['data' => str_contains($request->url(), 'deleted=true')
            ? []
            : [['id' => 'p1', 'name' => 'Beta', 'slug' => 'slug-p1', 'archived' => false]]]),
        'td.test/api/1.0/tasks*'                                                => Http::response(['data' => []]),
        'td.test/api/1.0/activity/worklog?company=coA&user=u1&from=2026-11-02*' => Http::response(['data' => [[
            ['userId' => 'u1', 'start' => '2026-11-03T09:00:00Z', 'time' => 3600, 'mode' => 'manual', 'projectId' => 'p1', 'reason' => 'Alpha reason'],
        ]]]),
        'td.test/api/1.0/activity/worklog?company=coB&user=u1&from=2026-11-02*' => Http::response(['data' => [[
            ['userId' => 'u1', 'start' => '2026-11-04T09:00:00Z', 'time' => 7200, 'mode' => 'computer', 'projectId' => 'p1'],
        ]]]),
        'td.test/api/1.0/activity/worklog*' => Http::response(['data' => [[]]]),
    ]);

    $this->runTimeDoctorImport($organizationA, $ownerA, '2026-11-02');
    $this->runTimeDoctorImport($organizationB, $ownerB, '2026-11-02');

    foreach ([[$organizationA, 3600, ['Alpha reason']], [$organizationB, 7200, []]] as [$organization, $seconds, $reasons]) {
        expect($organization->run(fn() => App\Models\TimeEntry::query()->pluck('tracked_seconds')->all()))->toBe([$seconds])
            ->and($organization->run(fn() => App\Models\TimeEntryAdjustment::query()->pluck('reason')->all()))->toBe($reasons)
            ->and($organization->run(fn() => App\Models\TimeDoctorImportWindow::query()->pluck('organization_id')->unique()->all()))->toBe([$organization->id])
            ->and(DB::table('project_user')->where('organization_id', $organization->id)->count())->toBe(1);
    }
});
