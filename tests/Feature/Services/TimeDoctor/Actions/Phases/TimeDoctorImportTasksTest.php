<?php

declare(strict_types = 1);

use App\Enums\TimeDoctorImportPhase;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    config(['queue.connections.redis-long-timeout' => ['driver' => 'sync']]);

    Notification::fake();
    Mail::fake();
});

test('tasks are created in their imported project with exact titles', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    $project                       = $organization->run(fn() => Project::factory()->create(['name' => 'Site', 'time_doctor_id' => 'p1']));
    Http::fake(['td.test/api/1.0/tasks*' => Http::response(['data' => [
        ['id' => 't1', 'project' => ['id' => 'p1'], 'name' => '[Dev] Login page', 'status' => 'active', 'active' => true, 'deletedAt' => null, 'modifiedAt' => '2020-01-01T00:00:00Z'],
        ['id' => 't2', 'project' => ['id' => 'p1'], 'name' => 'Archived one', 'status' => 'archived', 'active' => false, 'deletedAt' => '2025-01-01T00:00:00Z', 'modifiedAt' => '2020-01-01T00:00:00Z'],
    ]])]);

    $import = $this->runTimeDoctorPhase($organization, $connection, TimeDoctorImportPhase::Tasks);
    $tasks  = $organization->run(fn() => Task::query()->orderBy('time_doctor_id')->get());

    expect($tasks)->toHaveCount(2)
        ->and($tasks[0]->title)->toBe('[Dev] Login page')
        ->and($tasks[0]->project_id)->toBe($project->id)
        ->and($tasks[0]->is_ad_hoc)->toBeFalse()
        ->and($tasks[0]->time_doctor_id)->toBe('t1')
        ->and($tasks[1]->title)->toBe('Archived one')
        ->and($tasks[0]->updated_at?->isAfter(now()->subMinute()))->toBeTrue()
        ->and($import->summary['tasks']['created'])->toBe(2);
});

test('tasks without a project or with an unknown project are skipped and listed', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    $organization->run(fn() => Project::factory()->create(['name' => 'Site', 'time_doctor_id' => 'p1']));
    Http::fake(['td.test/api/1.0/tasks*' => Http::response(['data' => [
        ['id' => 't1', 'project' => null, 'name' => 'Loose', 'status' => 'active', 'active' => true, 'deletedAt' => null, 'modifiedAt' => '2020-01-01T00:00:00Z'],
        ['id' => 't2', 'project' => ['id' => 'p9'], 'name' => 'Orphan', 'status' => 'active', 'active' => true, 'deletedAt' => null, 'modifiedAt' => '2020-01-01T00:00:00Z'],
        ['id' => 't3', 'project' => ['id' => 'p1'], 'name' => 'Fine', 'status' => 'active', 'active' => true, 'deletedAt' => null, 'modifiedAt' => '2020-01-01T00:00:00Z'],
    ]])]);

    $import = $this->runTimeDoctorPhase($organization, $connection, TimeDoctorImportPhase::Tasks);
    $items  = $organization->run(fn() => $import->items()->orderBy('external_id')->get());

    expect($import->summary['tasks'])->toEqual(['created' => 1, 'updated' => 0, 'skipped' => 2, 'failed' => 0])
        ->and($items->pluck('external_id')->all())->toBe(['t1', 't2'])
        ->and($items[0]->reason)->toContain('no project')
        ->and($items[1]->reason)->toContain('not imported')
        ->and($organization->run(fn() => Task::query()->count()))->toBe(1);
});

test('an existing task with the same title in the project is reused and linked', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    $task                          = $organization->run(function () {
        $project = Project::factory()->create(['name' => 'Site', 'time_doctor_id' => 'p1']);

        return Task::factory()->create(['project_id' => $project->id, 'title' => 'Login']);
    });
    Http::fake(['td.test/api/1.0/tasks*' => Http::response(['data' => [
        ['id' => 't1', 'project' => ['id' => 'p1'], 'name' => 'Login', 'status' => 'active', 'active' => true, 'deletedAt' => null, 'modifiedAt' => '2020-01-01T00:00:00Z'],
    ]])]);

    $import = $this->runTimeDoctorPhase($organization, $connection, TimeDoctorImportPhase::Tasks);

    expect($organization->run(fn() => Task::query()->count()))->toBe(1)
        ->and($organization->run(fn() => $task->fresh()->time_doctor_id))->toBe('t1')
        ->and($import->summary['tasks'])->toEqual(['created' => 0, 'updated' => 1, 'skipped' => 0, 'failed' => 0]);
});
