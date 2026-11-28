<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Project;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
});

function membershipOf(Organization $organization, string $email): ?object
{
    return DB::table('organization_user')
        ->join('users', 'users.id', '=', 'organization_user.user_id')
        ->where('organization_user.organization_id', $organization->id)
        ->where('users.email', $email)
        ->select('organization_user.*', 'users.name', 'users.password')
        ->first();
}

test('active users are created as members and inactive or deleted ones are deactivated', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    Http::fake(['td.test/api/1.0/users*' => Http::response(['data' => [
        ['id' => 'u1', 'email' => 'bruno@example.com', 'name' => ' Bruno  Batista ', 'active' => true, 'deletedAt' => null],
        ['id' => 'u2', 'email' => 'off@example.com', 'name' => 'Off', 'active' => false, 'deletedAt' => null],
        ['id' => 'u3', 'email' => 'gone@example.com', 'name' => 'Gone', 'active' => true, 'deletedAt' => '2025-01-01T00:00:00Z'],
    ]])]);

    $summary = $this->runTimeDoctorEntities($organization, $connection)->import_summary;

    $bruno = membershipOf($organization, 'bruno@example.com');

    expect($bruno->name)->toBe(' Bruno  Batista ')
        ->and($bruno->time_doctor_id)->toBe('u1')
        ->and($bruno->deactivated_at)->toBeNull()
        ->and($bruno->password)->toBeNull()
        ->and($bruno->role_id)->toBe($organization->roleIdFor(DefaultOrganizationRoles::MEMBER))
        ->and(membershipOf($organization, 'off@example.com')->deactivated_at)->not->toBeNull()
        ->and(membershipOf($organization, 'gone@example.com')->deactivated_at)->not->toBeNull()
        ->and($summary['counts']['user']['created'])->toBe(3);

    Notification::assertNothingSent();
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
});

test('a user without email is skipped and listed', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    Http::fake(['td.test/api/1.0/users*' => Http::response(['data' => [
        ['id' => 'u1', 'email' => null, 'name' => 'No Mail', 'active' => true, 'deletedAt' => null],
        ['id' => 'u2', 'email' => '  ', 'name' => 'Blank', 'active' => true, 'deletedAt' => null],
    ]])]);

    $summary = $this->runTimeDoctorEntities($organization, $connection)->import_summary;
    $items   = $summary['skipped']['items'];

    expect($summary['counts']['user']['skipped'])->toBe(2)
        ->and($summary['counts']['user']['failed'])->toBe(0)
        ->and($items)->toHaveCount(2)
        ->and($items[0]['entity'])->toBe('user')
        ->and($items[0]['externalId'])->toBe('u1')
        ->and($items[0]['reason'])->not->toBe('')
        ->and(DB::table('organization_user')->where('organization_id', $organization->id)->count())->toBe(1);
});

test('an existing member is matched by email ignoring case and a new user is created beside them', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    $ana                           = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $ana->update(['email' => 'Ana@Example.com', 'name' => 'Ana Chronos']);

    Http::fake(['td.test/api/1.0/users*' => Http::response(['data' => [
        ['id' => 'u1', 'email' => 'ana@example.com', 'name' => 'Ana TD', 'active' => true, 'deletedAt' => null],
        ['id' => 'u2', 'email' => 'bruno@example.com', 'name' => 'Bruno', 'active' => true, 'deletedAt' => null],
    ]])]);

    $summary = $this->runTimeDoctorEntities($organization, $connection)->import_summary;

    $anaMembership = OrganizationUser::query()->forMember($organization, $ana)->sole();

    expect($anaMembership->time_doctor_id)->toBe('u1')
        ->and($anaMembership->role_id)->toBe($organization->roleIdFor(DefaultOrganizationRoles::MANAGER))
        ->and($ana->fresh()->name)->toBe('Ana Chronos')
        ->and(User::query()->whereRaw('lower(email) = ?', ['ana@example.com'])->count())->toBe(1)
        ->and(User::query()->where('email', 'bruno@example.com')->count())->toBe(1)
        ->and($summary['counts']['user']['updated'])->toBe(1)
        ->and($summary['counts']['user']['created'])->toBe(1)
        ->and(membershipOf($organization, 'bruno@example.com')->role_id)->toBe($organization->roleIdFor(DefaultOrganizationRoles::MEMBER));

    Notification::assertNothingSent();
    Mail::assertNothingSent();
});

test('a global user from another organization is attached, not duplicated', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    $outsider                      = User::factory()->withOrganization()->create(['email' => 'out@example.com']);

    Http::fake(['td.test/api/1.0/users*' => Http::response(['data' => [
        ['id' => 'u1', 'email' => 'out@example.com', 'name' => 'Out', 'active' => true, 'deletedAt' => null],
    ]])]);

    $summary = $this->runTimeDoctorEntities($organization, $connection)->import_summary;

    expect(User::query()->where('email', 'out@example.com')->count())->toBe(1)
        ->and(OrganizationUser::query()->forMember($organization, $outsider)->exists())->toBeTrue()
        ->and($summary['counts']['user']['created'])->toBe(1);
});

test('one failing user is listed and the import continues', function (): void {
    [$organization, $owner] = $this->connectedTimeDoctorOrganization();
    Http::fake([
        'td.test/api/1.0/login*' => Http::response(['data' => ['token' => 'fresh-token', 'expiresAt' => now()->addDay()->toIso8601String()]]),
        'td.test/api/1.0/users*' => Http::response(['data' => [
            ['id' => 'u1', 'email' => 'same@example.com', 'name' => 'First', 'active' => true, 'deletedAt' => null],
            ['id' => 'u2', 'email' => 'SAME@example.com', 'name' => 'Second', 'active' => true, 'deletedAt' => null],
            ['id' => 'u3', 'email' => 'ok@example.com', 'name' => 'Ok', 'active' => true, 'deletedAt' => null],
        ]]),
        'td.test/api/1.0/projects*' => fn(Request $request) => Http::response(['data' => str_contains($request->url(), 'deleted=true')
            ? []
            : [['id' => 'p1', 'name' => 'Site', 'slug' => 'site', 'archived' => false]]]),
        'td.test/api/1.0/tasks*'            => Http::response(['data' => []]),
        'td.test/api/1.0/activity/worklog*' => Http::response(['data' => [[]]]),
    ]);

    $summary = $this->runTimeDoctorImport($organization, $owner)->import_summary;

    expect($summary['counts']['user'])->toEqual(['created' => 2, 'updated' => 0, 'skipped' => 0, 'failed' => 1])
        ->and($summary['failed']['items'])->toHaveCount(1)
        ->and($summary['failed']['items'][0]['externalId'])->toBe('u2')
        ->and($summary['failed']['items'][0]['reason'])->toContain('already linked')
        ->and(membershipOf($organization, 'ok@example.com'))->not->toBeNull()
        ->and($organization->run(fn() => Project::query()->count()))->toBe(1);
});
