<?php

declare(strict_types = 1);

use App\Enums\TimeDoctorImportStatus;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    setUpTimeDoctorImport();
    $this->travelTo('2026-11-10 12:00:00');
});

/** @return array<string, mixed> */
function membershipCompany(array $rows): array
{
    return [
        'users'    => [tdUserRow('u1', 'ana@example.com', 'Ana'), tdUserRow('u2', 'bia@example.com', 'Bia')],
        'projects' => [tdProjectRow('p1', 'Alpha'), tdProjectRow('p2', 'Beta')],
        'tasks'    => [],
        'worklogs' => $rows,
    ];
}

function projectMembers(int $organizationId): array
{
    return DB::table('project_user')
        ->join('projects', 'projects.id', '=', 'project_user.project_id')
        ->join('organization_user', fn($join) => $join->on('organization_user.user_id', '=', 'project_user.user_id')->on('organization_user.organization_id', '=', 'project_user.organization_id'))
        ->where('project_user.organization_id', $organizationId)
        ->orderBy('projects.name')->orderBy('organization_user.time_doctor_id')
        ->get(['projects.name', 'organization_user.time_doctor_id'])
        ->map(fn($row) => "{$row->name}:{$row->time_doctor_id}")
        ->all();
}

test('users become members of the projects they have imported time on', function () {
    [$organization, $owner] = connectedTimeDoctorOrganization();
    fakeTimeDoctorCompany(membershipCompany([
        'u1' => [
            tdWorklogRow('u1', '2026-11-03T09:00:00Z', 3600, ['projectId' => 'p1']),
            tdWorklogRow('u1', '2026-11-03T11:00:00Z', 3600, ['projectId' => 'p1']),
            tdWorklogRow('u1', '2026-11-03T13:00:00Z', 3600, ['projectId' => 'p2']),
        ],
        'u2' => [tdWorklogRow('u2', '2026-11-03T09:00:00Z', 3600)],
    ]));

    $import = runTimeDoctorImport($organization, $owner, '2026-11-02');

    expect(projectMembers($organization->id))->toBe(['Alpha:u1', 'Beta:u1'])
        ->and($import->summary['memberships'])->toEqual(['created' => 2, 'updated' => 0, 'skipped' => 0, 'failed' => 0])
        ->and($import->status)->toBe(TimeDoctorImportStatus::Completed);
});

test('an existing membership is not duplicated and a re-run adds nothing', function () {
    [$organization, $owner, $connection] = connectedTimeDoctorOrganization();
    $company                             = membershipCompany(['u1' => [tdWorklogRow('u1', '2026-11-03T09:00:00Z', 3600, ['projectId' => 'p1'])]]);
    fakeTimeDoctorCompany($company);
    runTimeDoctorImport($organization, $owner, '2026-11-02');

    $organization->run(fn() => $connection->refresh()->update(['email' => 'a@b.com', 'password' => 'secret', 'status' => 'connected', 'token' => null]));
    $second = runTimeDoctorImport($organization, $owner, '2026-11-02');

    expect(DB::table('project_user')->where('organization_id', $organization->id)->count())->toBe(1)
        ->and($second->summary['memberships'])->toEqual(['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0]);
});
