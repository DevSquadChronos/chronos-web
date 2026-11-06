<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Creates one row carrying the TD identity inside the given organization.
 * Each case: [table, column, make(organization, identity): void]
 */
dataset('time doctor identities', [
    'projects' => ['projects', 'time_doctor_id', fn(Organization $organization, ?string $identity) => $organization->run(
        fn() => Project::factory()->create(['time_doctor_id' => $identity])
    )],
    'tasks' => ['tasks', 'time_doctor_id', fn(Organization $organization, ?string $identity) => $organization->run(
        fn() => Task::factory()->create(['time_doctor_id' => $identity])
    )],
    'time entries' => ['time_entries', 'time_doctor_key', fn(Organization $organization, ?string $identity) => $organization->run(
        fn() => TimeEntry::factory()->create(['time_doctor_key' => $identity])
    )],
    'memberships' => ['organization_user', 'time_doctor_id', function (Organization $organization, ?string $identity) {
        $organization->users()->attach(User::factory()->create(), [
            'role_id'        => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER),
            'time_doctor_id' => $identity,
        ]);
    }],
]);

test('a duplicate identity in the same organization is rejected', function (string $table, string $column, Closure $make) {
    $organization = Organization::factory()->create();

    $make($organization, 'td-1');

    expect(fn() => $make($organization, 'td-1'))->toThrow(UniqueConstraintViolationException::class);
})->with('time doctor identities');

test('two organizations may reuse the same identity', function (string $table, string $column, Closure $make) {
    $make(Organization::factory()->create(), 'td-1');
    $make(Organization::factory()->create(), 'td-1');

    expect(DB::table($table)->where($column, 'td-1')->count())->toBe(2);
})->with('time doctor identities');

test('rows without an identity never collide', function (string $table, string $column, Closure $make) {
    $organization = Organization::factory()->create();

    $make($organization, null);
    $make($organization, null);

    expect(DB::table($table)->where('organization_id', $organization->id)->whereNull($column)->count())->toBeGreaterThanOrEqual(2);
})->with('time doctor identities');

test('an explicit updated_at survives saving a task or time entry', function () {
    $organization = Organization::factory()->create();

    $organization->run(function () {
        $moment = now()->subYear()->startOfSecond();

        foreach ([Task::factory()->create(), TimeEntry::factory()->create()] as $model) {
            $model->updated_at = $moment;
            $model->save();

            expect($model->fresh()->updated_at->equalTo($moment))->toBeTrue();
        }
    });
});
