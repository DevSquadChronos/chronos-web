<?php

declare(strict_types = 1);

use App\Enums\TimeDoctorImportEntity;
use App\Enums\TimeDoctorImportItemOutcome;
use App\Enums\TimeDoctorImportStatus;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Project;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(fn() => setUpTimeDoctorImport());

function membershipOf(Organization $organization, string $email): ?object
{
    return DB::table('organization_user')
        ->join('users', 'users.id', '=', 'organization_user.user_id')
        ->where('organization_user.organization_id', $organization->id)
        ->where('users.email', $email)
        ->select('organization_user.*', 'users.name', 'users.password')
        ->first();
}

test('active users are created as members and inactive or deleted ones are deactivated', function () {
    [$organization, $owner] = connectedTimeDoctorOrganization();
    fakeTimeDoctorCompany(['users' => [
        tdUserRow('u1', 'bruno@example.com', ' Bruno  Batista '),
        tdUserRow('u2', 'off@example.com', 'Off', active: false),
        tdUserRow('u3', 'gone@example.com', 'Gone', deletedAt: '2025-01-01T00:00:00Z'),
    ]]);

    $import = runTimeDoctorImport($organization, $owner);

    $bruno = membershipOf($organization, 'bruno@example.com');

    expect($bruno->name)->toBe(' Bruno  Batista ')
        ->and($bruno->time_doctor_id)->toBe('u1')
        ->and($bruno->deactivated_at)->toBeNull()
        ->and($bruno->password)->toBeNull()
        ->and($bruno->role_id)->toBe($organization->roleIdFor(DefaultOrganizationRoles::MEMBER))
        ->and(membershipOf($organization, 'off@example.com')->deactivated_at)->not->toBeNull()
        ->and(membershipOf($organization, 'gone@example.com')->deactivated_at)->not->toBeNull()
        ->and($import->summary['users']['created'])->toBe(3);

    Notification::assertNothingSent();
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
});

test('a user without email is skipped and listed', function () {
    [$organization, $owner] = connectedTimeDoctorOrganization();
    fakeTimeDoctorCompany(['users' => [tdUserRow('u1', null, 'No Mail'), tdUserRow('u2', '  ', 'Blank')]]);

    $import = runTimeDoctorImport($organization, $owner);
    $items  = $organization->run(fn() => $import->items()->orderBy('external_id')->get());

    expect($import->summary['users']['skipped'])->toBe(2)
        ->and($import->status)->toBe(TimeDoctorImportStatus::CompletedWithFailures)
        ->and($items)->toHaveCount(2)
        ->and($items[0]->entity)->toBe(TimeDoctorImportEntity::User)
        ->and($items[0]->outcome)->toBe(TimeDoctorImportItemOutcome::Skipped)
        ->and($items[0]->external_id)->toBe('u1')
        ->and($items[0]->reason)->not->toBe('');
    expect(DB::table('organization_user')->where('organization_id', $organization->id)->count())->toBe(1);
});

test('an existing member is matched by email ignoring case and a new user is created beside them', function () {
    [$organization, $owner] = connectedTimeDoctorOrganization();
    $ana                    = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $ana->update(['email' => 'Ana@Example.com', 'name' => 'Ana Chronos']);
    $usersBefore = User::query()->count();

    fakeTimeDoctorCompany(['users' => [
        tdUserRow('u1', 'ana@example.com', 'Ana TD'),
        tdUserRow('u2', 'bruno@example.com', 'Bruno'),
    ]]);

    $import = runTimeDoctorImport($organization, $owner);

    $anaMembership = OrganizationUser::query()->forMember($organization, $ana)->sole();

    expect($anaMembership->time_doctor_id)->toBe('u1')
        ->and($anaMembership->role_id)->toBe($organization->roleIdFor(DefaultOrganizationRoles::MANAGER))
        ->and($ana->fresh()->name)->toBe('Ana Chronos')
        ->and(User::query()->count())->toBe($usersBefore + 1)
        ->and($import->summary['users']['updated'])->toBe(1)
        ->and($import->summary['users']['created'])->toBe(1)
        ->and(membershipOf($organization, 'bruno@example.com')->role_id)->toBe($organization->roleIdFor(DefaultOrganizationRoles::MEMBER));

    Notification::assertNothingSent();
    Mail::assertNothingSent();
});

test('a global user from another organization is attached, not duplicated', function () {
    [$organization, $owner] = connectedTimeDoctorOrganization();
    $outsider               = User::factory()->withOrganization()->create(['email' => 'out@example.com']);
    $usersBefore            = User::query()->count();

    fakeTimeDoctorCompany(['users' => [tdUserRow('u1', 'out@example.com', 'Out')]]);

    $import = runTimeDoctorImport($organization, $owner);

    expect(User::query()->count())->toBe($usersBefore)
        ->and(OrganizationUser::query()->forMember($organization, $outsider)->exists())->toBeTrue()
        ->and($import->summary['users']['created'])->toBe(1);
});

test('one failing user is listed and the import continues', function () {
    [$organization, $owner] = connectedTimeDoctorOrganization();
    fakeTimeDoctorCompany([
        'users'    => [tdUserRow('u1', 'same@example.com', 'First'), tdUserRow('u2', 'SAME@example.com', 'Second'), tdUserRow('u3', 'ok@example.com', 'Ok')],
        'projects' => [tdProjectRow('p1', 'Site')],
    ]);

    $import = runTimeDoctorImport($organization, $owner);
    $failed = $organization->run(fn() => $import->items()->where('outcome', 'failed')->sole());

    expect($import->status)->toBe(TimeDoctorImportStatus::CompletedWithFailures)
        ->and($import->summary['users'])->toEqual(['created' => 2, 'updated' => 0, 'skipped' => 0, 'failed' => 1])
        ->and($failed->external_id)->toBe('u2')
        ->and($failed->reason)->toContain('already linked')
        ->and(membershipOf($organization, 'ok@example.com'))->not->toBeNull()
        ->and($organization->run(fn() => Project::query()->count()))->toBe(1);
});
