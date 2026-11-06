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
