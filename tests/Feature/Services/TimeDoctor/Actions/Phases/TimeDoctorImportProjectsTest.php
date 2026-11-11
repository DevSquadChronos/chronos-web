<?php

declare(strict_types = 1);

use App\Enums\TimeDoctorImportPhase;
use App\Models\Project;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    config(['queue.connections.redis-long-timeout' => ['driver' => 'sync']]);

    Notification::fake();
    Mail::fake();
});

test('active and archived projects are created with exact names', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    Http::fake(['td.test/api/1.0/projects*' => fn(Request $request) => Http::response(['data' => str_contains($request->url(), 'deleted=true')
        ? [['id' => 'p2', 'name' => 'Old Thing', 'slug' => 'old-thing', 'archived' => true]]
        : [['id' => 'p1', 'name' => ' Marketing Site ', 'slug' => 'marketing-site', 'archived' => false]]])]);

    $import = $this->runTimeDoctorPhase($organization, $connection, TimeDoctorImportPhase::Projects);

    $projects = $organization->run(fn() => Project::query()->orderBy('time_doctor_id')->get());

    expect($projects)->toHaveCount(2)
        ->and($projects[0]->name)->toBe(' Marketing Site ')
        ->and($projects[0]->archived_at)->toBeNull()
        ->and($projects[1]->name)->toBe('Old Thing')
        ->and($projects[1]->archived_at)->not->toBeNull()
        ->and($import->summary['projects']['created'])->toBe(2);
});

test('an existing project with the same name is reused and linked', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    $existing                      = $organization->run(fn() => Project::factory()->create(['name' => 'Billing']));
    Http::fake(['td.test/api/1.0/projects*' => fn(Request $request) => Http::response(['data' => str_contains($request->url(), 'deleted=true')
        ? [['id' => 'p1', 'name' => 'Billing', 'slug' => 'billing', 'archived' => true]]
        : []])]);

    $import = $this->runTimeDoctorPhase($organization, $connection, TimeDoctorImportPhase::Projects);

    $projects = $organization->run(fn() => Project::query()->get());

    expect($projects)->toHaveCount(1)
        ->and($projects[0]->id)->toBe($existing->id)
        ->and($projects[0]->time_doctor_id)->toBe('p1')
        ->and($projects[0]->archived_at)->not->toBeNull()
        ->and($import->summary['projects'])->toEqual(['created' => 0, 'updated' => 1, 'skipped' => 0, 'failed' => 0]);
});

test('a linked project is renamed and keeps its archived state', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    $project                       = $organization->run(fn() => Project::factory()->create(['name' => 'Old', 'time_doctor_id' => 'p1']));
    Http::fake(['td.test/api/1.0/projects*' => fn(Request $request) => Http::response(['data' => str_contains($request->url(), 'deleted=true')
        ? [['id' => 'p1', 'name' => 'New', 'slug' => 'new', 'archived' => true]]
        : []])]);

    $this->runTimeDoctorPhase($organization, $connection, TimeDoctorImportPhase::Projects);

    $project = $organization->run(fn() => $project->fresh());

    expect($project->name)->toBe('New')
        ->and($project->archived_at)->toBeNull();
});

test('a rename colliding with another project is listed and the import continues', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    $organization->run(function (): void {
        Project::factory()->create(['name' => 'Old', 'time_doctor_id' => 'p1']);
        Project::factory()->create(['name' => 'Taken']);
    });
    Http::fake(['td.test/api/1.0/projects*' => fn(Request $request) => Http::response(['data' => str_contains($request->url(), 'deleted=true')
        ? []
        : [
            ['id' => 'p1', 'name' => 'Taken', 'slug' => 'taken', 'archived' => false],
            ['id' => 'p2', 'name' => 'Fresh', 'slug' => 'fresh', 'archived' => false],
        ]])]);

    $import = $this->runTimeDoctorPhase($organization, $connection, TimeDoctorImportPhase::Projects);
    $item   = $organization->run(fn() => $import->items()->sole());

    expect($item->external_id)->toBe('p1')
        ->and($item->reason)->toContain('already used')
        ->and($import->summary['projects']['created'])->toBe(1)
        ->and($import->summary['projects']['failed'])->toBe(1)
        ->and($organization->run(fn() => Project::query()->where('name', 'Fresh')->exists()))->toBeTrue();
});
