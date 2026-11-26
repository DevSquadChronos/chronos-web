<?php

declare(strict_types = 1);

use App\Services\TimeDoctor\DTO\TimeDoctorTask;
use App\Services\TimeDoctor\Facades\TimeDoctor;
use Illuminate\Support\Facades\Http;

it('maps task fields', function (): void {
    Http::fake(['td.test/api/1.0/tasks*' => Http::response(['data' => [
        ['id' => 't1', 'name' => '[Dev] Login page', 'status' => 'Active', 'active' => true, 'project' => ['id' => 'p1'], 'deletedAt' => null, 'modifiedAt' => '2026-05-06T07:08:09Z'],
        ['id' => 't2', 'name' => 'Loose', 'status' => null, 'active' => false, 'deletedAt' => '2026-02-03T00:00:00Z'],
    ]])]);

    $tasks = TimeDoctor::tasks()->list('tok', 'c1')->first();

    expect($tasks[0])->toBeInstanceOf(TimeDoctorTask::class)
        ->and($tasks[0]->projectId)->toBe('p1')
        ->and($tasks[0]->name)->toBe('[Dev] Login page')
        ->and($tasks[0]->status)->toBe('Active')
        ->and($tasks[0]->modifiedAt?->toIso8601ZuluString())->toBe('2026-05-06T07:08:09Z')
        ->and($tasks[1]->projectId)->toBeNull()
        ->and($tasks[1]->active)->toBeFalse()
        ->and($tasks[1]->deletedAt?->toIso8601ZuluString())->toBe('2026-02-03T00:00:00Z');
});
