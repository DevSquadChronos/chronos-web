<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\Task;
use App\Models\TimeDoctorImportItem;
use Illuminate\Support\Facades\DB;

beforeEach(fn() => setUpTimeDoctorImport());

test('two organizations import only their own company', function () {
    [$organizationA, $ownerA] = connectedTimeDoctorOrganization('coA');
    [$organizationB, $ownerB] = connectedTimeDoctorOrganization('coB');

    fakeTimeDoctorCompanies([
        'coA' => [
            'users'    => [tdUserRow('u1', 'a@example.com', 'A'), tdUserRow('u2', null, 'No mail')],
            'projects' => [tdProjectRow('p1', 'Alpha')],
            'tasks'    => [tdTaskRow('t1', 'p1', 'Alpha task')],
        ],
        'coB' => [
            'users'    => [tdUserRow('u1', 'b@example.com', 'B')],
            'projects' => [tdProjectRow('p1', 'Beta')],
            'tasks'    => [tdTaskRow('t1', 'p1', 'Beta task')],
        ],
    ]);

    runTimeDoctorImport($organizationA, $ownerA);
    runTimeDoctorImport($organizationB, $ownerB);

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

test('two organizations import only their own worklogs, adjustments and memberships', function () {
    $this->travelTo('2026-11-10 12:00:00');

    [$organizationA, $ownerA] = connectedTimeDoctorOrganization('coA');
    [$organizationB, $ownerB] = connectedTimeDoctorOrganization('coB');

    fakeTimeDoctorCompanies([
        'coA' => [
            'users'    => [tdUserRow('u1', 'a@example.com', 'A')],
            'projects' => [tdProjectRow('p1', 'Alpha')],
            'worklogs' => ['u1' => [tdWorklogRow('u1', '2026-11-03T09:00:00Z', 3600, ['projectId' => 'p1', 'mode' => 'manual', 'reason' => 'Alpha reason'])]],
        ],
        'coB' => [
            'users'    => [tdUserRow('u1', 'b@example.com', 'B')],
            'projects' => [tdProjectRow('p1', 'Beta')],
            'worklogs' => ['u1' => [tdWorklogRow('u1', '2026-11-04T09:00:00Z', 7200, ['projectId' => 'p1'])]],
        ],
    ]);

    runTimeDoctorImport($organizationA, $ownerA, '2026-11-02');
    runTimeDoctorImport($organizationB, $ownerB, '2026-11-02');

    foreach ([[$organizationA, 3600, ['Alpha reason']], [$organizationB, 7200, []]] as [$organization, $seconds, $reasons]) {
        expect($organization->run(fn() => App\Models\TimeEntry::query()->pluck('tracked_seconds')->all()))->toBe([$seconds])
            ->and($organization->run(fn() => App\Models\TimeEntryAdjustment::query()->pluck('reason')->all()))->toBe($reasons)
            ->and($organization->run(fn() => App\Models\TimeDoctorImportWindow::query()->pluck('organization_id')->unique()->all()))->toBe([$organization->id])
            ->and(DB::table('project_user')->where('organization_id', $organization->id)->count())->toBe(1);
    }
});
