<?php

declare(strict_types = 1);

use App\Enums\TimeDoctorImportPhase;
use App\Models\Project;
use App\Models\TimeEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    config(['queue.connections.redis-long-timeout' => ['driver' => 'sync']]);

    Notification::fake();
    Mail::fake();
    $this->travelTo('2026-11-10 12:00:00');
});

/** @return list<string> */
function projectMembers(int $organizationId): array
{
    return DB::table('project_user')
        ->join('projects', 'projects.id', '=', 'project_user.project_id')
        ->join('users', 'users.id', '=', 'project_user.user_id')
        ->where('project_user.organization_id', $organizationId)
        ->orderBy('projects.name')->orderBy('users.name')
        ->get(['projects.name as project', 'users.name as member'])
        ->map(fn($row) => "{$row->project}:{$row->member}")
        ->all();
}

test('users become members of the projects they have imported time on', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    $ana                           = activeMemberOf($organization);
    $bia                           = activeMemberOf($organization);
    $ana->update(['name' => 'Ana']);
    $bia->update(['name' => 'Bia']);
    $organization->run(function () use ($ana, $bia): void {
        $alpha = Project::factory()->create(['name' => 'Alpha']);
        $beta  = Project::factory()->create(['name' => 'Beta']);

        TimeEntry::factory()->forProject($alpha)->forUser($ana->id)->create(['time_doctor_key' => 'k1']);
        TimeEntry::factory()->forProject($alpha)->forUser($ana->id)->create(['time_doctor_key' => 'k2']);
        TimeEntry::factory()->forProject($beta)->forUser($ana->id)->create(['time_doctor_key' => 'k3']);
        TimeEntry::factory()->forUser($bia->id)->state(['project_id' => null, 'time_doctor_key' => 'k4'])->create();
    });

    $import = $this->runTimeDoctorPhase($organization, $connection, TimeDoctorImportPhase::Memberships);

    expect(projectMembers($organization->id))->toBe(['Alpha:Ana', 'Beta:Ana'])
        ->and($import->summary['memberships'])->toEqual(['created' => 2, 'updated' => 0, 'skipped' => 0, 'failed' => 0]);
});

test('an existing membership is not duplicated and a re-run adds nothing', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    $ana                           = activeMemberOf($organization);
    $organization->run(fn() => TimeEntry::factory()
        ->forProject(Project::factory()->create(['name' => 'Alpha']))
        ->forUser($ana->id)
        ->create(['time_doctor_key' => 'k1']));
    $this->runTimeDoctorPhase($organization, $connection, TimeDoctorImportPhase::Memberships);

    $second = $this->runTimeDoctorPhase($organization, $connection, TimeDoctorImportPhase::Memberships);

    expect(DB::table('project_user')->where('organization_id', $organization->id)->count())->toBe(1)
        ->and($second->summary['memberships'])->toEqual(['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0]);
});
