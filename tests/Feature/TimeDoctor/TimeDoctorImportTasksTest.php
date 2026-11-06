<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\Task;

beforeEach(fn() => setUpTimeDoctorImport());

test('tasks are created in their imported project with exact titles', function () {
    [$organization, $owner] = connectedTimeDoctorOrganization();
    fakeTimeDoctorCompany([
        'projects' => [tdProjectRow('p1', 'Site')],
        'tasks'    => [
            tdTaskRow('t1', 'p1', '[Dev] Login page'),
            tdTaskRow('t2', 'p1', 'Archived one', ['status' => 'archived', 'active' => false, 'deletedAt' => '2025-01-01T00:00:00Z']),
        ],
    ]);

    $import = runTimeDoctorImport($organization, $owner);

    $project = $organization->run(fn() => Project::query()->sole());
    $tasks   = $organization->run(fn() => Task::query()->orderBy('time_doctor_id')->get());

    expect($tasks)->toHaveCount(2)
        ->and($tasks[0]->title)->toBe('[Dev] Login page')
        ->and($tasks[0]->project_id)->toBe($project->id)
        ->and($tasks[0]->is_ad_hoc)->toBeFalse()
        ->and($tasks[0]->time_doctor_id)->toBe('t1')
        ->and($tasks[1]->title)->toBe('Archived one')
        ->and($tasks[0]->updated_at?->isAfter(now()->subMinute()))->toBeTrue()
        ->and($import->summary['tasks']['created'])->toBe(2);
});

test('tasks without a project or with an unknown project are skipped and listed', function () {
    [$organization, $owner] = connectedTimeDoctorOrganization();
    fakeTimeDoctorCompany([
        'projects' => [tdProjectRow('p1', 'Site')],
        'tasks'    => [tdTaskRow('t1', null, 'Loose'), tdTaskRow('t2', 'p9', 'Orphan'), tdTaskRow('t3', 'p1', 'Fine')],
    ]);

    $import = runTimeDoctorImport($organization, $owner);
    $items  = $organization->run(fn() => $import->items()->orderBy('external_id')->get());

    expect($import->summary['tasks'])->toEqual(['created' => 1, 'updated' => 0, 'skipped' => 2, 'failed' => 0])
        ->and($items->pluck('external_id')->all())->toBe(['t1', 't2'])
        ->and($items[0]->reason)->toContain('no project')
        ->and($items[1]->reason)->toContain('not imported')
        ->and($organization->run(fn() => Task::query()->count()))->toBe(1);
});

test('an existing task with the same title in the project is reused and linked', function () {
    [$organization, $owner] = connectedTimeDoctorOrganization();
    $task                   = $organization->run(function () {
        $project = Project::factory()->create(['name' => 'Site']);

        return Task::factory()->create(['project_id' => $project->id, 'title' => 'Login']);
    });
    fakeTimeDoctorCompany(['projects' => [tdProjectRow('p1', 'Site')], 'tasks' => [tdTaskRow('t1', 'p1', 'Login')]]);

    $import = runTimeDoctorImport($organization, $owner);

    expect($organization->run(fn() => Task::query()->count()))->toBe(1)
        ->and($organization->run(fn() => $task->fresh()->time_doctor_id))->toBe('t1')
        ->and($import->summary['tasks'])->toEqual(['created' => 0, 'updated' => 1, 'skipped' => 0, 'failed' => 0]);
});
