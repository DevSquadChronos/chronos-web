<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\TimeDoctorConnection;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

function resetTimeDoctorFake(): void
{
    Http::swap(new Factory());
    Http::preventStrayRequests();
}

/** @param list<array<string, mixed>> $companies */
function fakeTimeDoctor(array $companies, ?int $loginStatus = null, ?string $loginError = null): void
{
    resetTimeDoctorFake();

    Http::fake([
        'td.test/api/1.0/login' => $loginStatus !== null
            ? Http::response($loginError === null ? [] : ['error' => $loginError], $loginStatus)
            : Http::response(['data' => ['token' => 'td-token-secret', 'expiresAt' => '2026-12-01T10:00:00+00:00']]),
        'td.test/api/1.0/authorization*' => Http::response(['data' => ['id' => 'u1', 'email' => 'boss@example.com', 'name' => 'Boss', 'companies' => $companies]]),
    ]);
}

/** @return array<string, mixed> */
function tdCompany(string $id, string $name, string $role = 'owner'): array
{
    return ['id' => $id, 'name' => $name, 'role' => $role, 'timezone' => 'Europe/Lisbon'];
}

function tdRoute(string $name, Organization $organization): string
{
    return route("integrations.time-doctor.{$name}", ['organization' => $organization->slug]);
}

/** @return array{User, Organization} */
function tdOwner(): array
{
    $owner = User::factory()->withOrganization()->create();

    return [$owner, $owner->currentOrganization];
}

function tdConnections(Organization $organization): int
{
    return DB::table('time_doctor_connections')->where('organization_id', $organization->id)->count();
}

test('an owner connects with a single eligible company and credentials are stored encrypted', function (): void {
    [$owner, $organization] = tdOwner();
    fakeTimeDoctor([tdCompany('c1', 'Acme'), tdCompany('c2', 'Other', 'user')]);

    actingAs($owner)
        ->post(tdRoute('connect', $organization), ['email' => 'boss@example.com', 'password' => 'hunter2-secret'])
        ->assertRedirect(route('integrations.index', ['organization' => $organization->slug]))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Time Doctor connected to Acme']);

    $row = DB::table('time_doctor_connections')->where('organization_id', $organization->id)->first();

    expect($row->company_id)->toBe('c1')
        ->and($row->company_name)->toBe('Acme')
        ->and($row->company_timezone)->toBe('Europe/Lisbon')
        ->and($row->connected_by_user_id)->toBe($owner->id)
        ->and($row->email)->not->toBe('boss@example.com')
        ->and($row->password)->not->toContain('hunter2-secret')
        ->and($row->token)->not->toContain('td-token-secret')
        ->and(Crypt::decryptString($row->password))->toBe('hunter2-secret');

    $connection = $organization->run(fn() => TimeDoctorConnection::query()->firstOrFail());

    expect($connection->email)->toBe('boss@example.com')
        ->and($connection->token)->toBe('td-token-secret')
        ->and($connection->token_expires_at)->not->toBeNull();
});

test('an organization admin may connect', function (): void {
    [, $organization] = tdOwner();
    fakeTimeDoctor([tdCompany('c1', 'Acme', 'admin')]);

    actingAs(activeMemberOf($organization, DefaultOrganizationRoles::ADMIN))
        ->post(tdRoute('connect', $organization), ['email' => 'boss@example.com', 'password' => 'secret'])
        ->assertSessionHasNoErrors();

    expect(tdConnections($organization))->toBe(1);
});

test('reconnecting updates the single connection', function (): void {
    [$owner, $organization] = tdOwner();

    $organization->run(fn() => TimeDoctorConnection::factory()->withoutCredentials()->create(['company_id' => 'old', 'company_name' => 'Old Co']));
    fakeTimeDoctor([tdCompany('c1', 'Acme')]);

    actingAs($owner)
        ->post(tdRoute('connect', $organization), ['email' => 'boss@example.com', 'password' => 'secret'])
        ->assertSessionHasNoErrors();

    $connection = $organization->run(fn() => TimeDoctorConnection::query()->sole());

    expect($connection->company_id)->toBe('c1')
        ->and($connection->credentialsAreStored())->toBeTrue()
        ->and($connection->connected_by_user_id)->toBe($owner->id);
});

test('connect failures show a clear error and save nothing', function (array $companies, ?int $status, ?string $error, string $message): void {
    [$owner, $organization] = tdOwner();
    fakeTimeDoctor($companies, $status, $error);

    actingAs($owner)
        ->post(tdRoute('connect', $organization), ['email' => 'boss@example.com', 'password' => 'hunter2-secret'])
        ->assertSessionHasErrors(['email' => $message]);

    expect(tdConnections($organization))->toBe(0)
        ->and(session()->has('time_doctor_pending_connect'))->toBeFalse()
        ->and(json_encode(session()->all()))->not->toContain('hunter2-secret');
})->with([
    'two-factor'        => [[], 400, 'totpNeeded', 'Two-factor authentication is not supported. Disable it on the Time Doctor account and try again.'],
    'lockout'           => [[], 400, 'tooManyFailedLogin', 'Time Doctor locked this account after too many failed logins. Try again later.'],
    'wrong password'    => [[], 401, null, 'The Time Doctor email or password is incorrect.'],
    'not company admin' => [[['id' => 'c2', 'name' => 'Other', 'role' => 'user']], null, null, 'This Time Doctor account is not an owner or admin of any company. Sign in with an owner or admin account.'],
    'no companies'      => [[], null, null, 'This Time Doctor account is not an owner or admin of any company. Sign in with an owner or admin account.'],
    'server error'      => [[], 500, null, 'Time Doctor could not be reached. Try again in a few minutes.'],
]);

test('a failed attempt drops a pending company pick', function (): void {
    [$owner, $organization] = tdOwner();
    fakeTimeDoctor([tdCompany('c1', 'Acme'), tdCompany('c2', 'Beta')]);

    actingAs($owner)->post(tdRoute('connect', $organization), ['email' => 'boss@example.com', 'password' => 'secret']);

    expect(session()->has('time_doctor_pending_connect'))->toBeTrue();

    fakeTimeDoctor([], 401);

    post(tdRoute('connect', $organization), ['email' => 'boss@example.com', 'password' => 'wrong'])->assertSessionHasErrors('email');

    expect(session()->has('time_doctor_pending_connect'))->toBeFalse();
});

test('credentials are validated', function (): void {
    [$owner, $organization] = tdOwner();

    actingAs($owner)
        ->post(tdRoute('connect', $organization), ['email' => 'nope'])
        ->assertSessionHasErrors(['email' => 'Enter a valid email address.', 'password' => 'Enter the Time Doctor password.']);
});

test('several eligible companies ask for a pick and save only after the choice', function (): void {
    [$owner, $organization] = tdOwner();
    fakeTimeDoctor([tdCompany('c1', 'Acme'), tdCompany('c2', 'Beta', 'admin'), tdCompany('c3', 'Gamma', 'user')]);

    actingAs($owner)
        ->post(tdRoute('connect', $organization), ['email' => 'boss@example.com', 'password' => 'hunter2-secret'])
        ->assertSessionHasNoErrors();

    expect(tdConnections($organization))->toBe(0)
        ->and(json_encode(session()->all()))->not->toContain('hunter2-secret')
        ->and(json_encode(session()->all()))->not->toContain('td-token-secret');

    get(route('integrations.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('timeDoctor', null)
            ->where('timeDoctorCompanies', [['id' => 'c1', 'name' => 'Acme'], ['id' => 'c2', 'name' => 'Beta']]));

    post(tdRoute('company', $organization), ['company_id' => 'c2'])
        ->assertRedirect(route('integrations.index', ['organization' => $organization->slug]))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Time Doctor connected to Beta']);

    $connection = $organization->run(fn() => TimeDoctorConnection::query()->sole());

    expect($connection->company_id)->toBe('c2')
        ->and($connection->email)->toBe('boss@example.com')
        ->and($connection->password)->toBe('hunter2-secret')
        ->and(session()->has('time_doctor_pending_connect'))->toBeFalse();

    get(route('integrations.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('timeDoctorCompanies', null));
});

test('a company the account does not administer is refused', function (string $companyId): void {
    [$owner, $organization] = tdOwner();
    fakeTimeDoctor([tdCompany('c1', 'Acme'), tdCompany('c2', 'Beta'), tdCompany('c3', 'Gamma', 'user')]);

    actingAs($owner)->post(tdRoute('connect', $organization), ['email' => 'boss@example.com', 'password' => 'secret']);

    post(tdRoute('company', $organization), ['company_id' => $companyId])
        ->assertSessionHasErrors(['company_id' => 'This Time Doctor account is not an owner or admin of that company.']);

    expect(tdConnections($organization))->toBe(0);
})->with(['non-admin company' => 'c3', 'unknown company' => 'zzz']);

test('a company pick fails when the account lost admin rights meanwhile', function (): void {
    [$owner, $organization] = tdOwner();
    fakeTimeDoctor([tdCompany('c1', 'Acme'), tdCompany('c2', 'Beta')]);

    actingAs($owner)->post(tdRoute('connect', $organization), ['email' => 'boss@example.com', 'password' => 'secret']);

    fakeTimeDoctor([tdCompany('c1', 'Acme'), tdCompany('c2', 'Beta', 'user')]);

    post(tdRoute('company', $organization), ['company_id' => 'c2'])
        ->assertSessionHasErrors(['company_id' => 'This Time Doctor account is not an owner or admin of that company.']);

    expect(tdConnections($organization))->toBe(0);
});

test('a stale or missing pending sign-in asks to sign in again', function (): void {
    [$owner, $organization] = tdOwner();
    fakeTimeDoctor([tdCompany('c1', 'Acme'), tdCompany('c2', 'Beta')]);

    actingAs($owner)
        ->post(tdRoute('company', $organization), ['company_id' => 'c1'])
        ->assertSessionHasErrors(['company_id' => 'Your Time Doctor sign-in expired. Enter your credentials again.']);

    post(tdRoute('connect', $organization), ['email' => 'boss@example.com', 'password' => 'secret']);

    $this->travel(16)->minutes();

    post(tdRoute('company', $organization), ['company_id' => 'c1'])
        ->assertSessionHasErrors(['company_id' => 'Your Time Doctor sign-in expired. Enter your credentials again.']);

    expect(tdConnections($organization))->toBe(0);
});

test('a pending sign-in whose token expired asks to sign in again', function (): void {
    [$owner, $organization] = tdOwner();
    fakeTimeDoctor([tdCompany('c1', 'Acme'), tdCompany('c2', 'Beta')]);

    actingAs($owner)->post(tdRoute('connect', $organization), ['email' => 'boss@example.com', 'password' => 'secret']);

    resetTimeDoctorFake();
    Http::fake(['td.test/api/1.0/authorization*' => Http::response([], 401)]);

    post(tdRoute('company', $organization), ['company_id' => 'c1'])
        ->assertSessionHasErrors(['company_id' => 'Your Time Doctor sign-in expired. Enter your credentials again.']);

    expect(tdConnections($organization))->toBe(0)
        ->and(session()->has('time_doctor_pending_connect'))->toBeFalse();
});

test('a pending sign-in does not carry over to another user', function (): void {
    [$owner, $organization] = tdOwner();
    fakeTimeDoctor([tdCompany('c1', 'Acme'), tdCompany('c2', 'Beta')]);

    actingAs($owner)->post(tdRoute('connect', $organization), ['email' => 'boss@example.com', 'password' => 'secret']);

    $admin = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);

    actingAs($admin)
        ->post(tdRoute('company', $organization), ['company_id' => 'c1'])
        ->assertSessionHasErrors('company_id');

    expect(tdConnections($organization))->toBe(0);
});

test('members without owner or admin role are forbidden', function (string $route): void {
    [, $organization] = tdOwner();
    fakeTimeDoctor([tdCompany('c1', 'Acme')]);

    foreach ([DefaultOrganizationRoles::MANAGER, DefaultOrganizationRoles::MEMBER] as $role) {
        actingAs(activeMemberOf($organization, $role))
            ->post(tdRoute($route, $organization), ['email' => 'boss@example.com', 'password' => 'secret', 'company_id' => 'c1'])
            ->assertForbidden();
    }

    Http::assertNothingSent();

    expect(tdConnections($organization))->toBe(0);
})->with(['connect', 'company']);

test('a company pick while Time Doctor is unavailable is logged and can be retried', function (): void {
    [$owner, $organization] = tdOwner();
    fakeTimeDoctor([tdCompany('c1', 'Acme'), tdCompany('c2', 'Beta')]);

    actingAs($owner)->post(tdRoute('connect', $organization), ['email' => 'boss@example.com', 'password' => 'secret']);

    resetTimeDoctorFake();
    Http::fake(['td.test/api/1.0/authorization*' => Http::response([], 503)]);
    Log::spy();

    post(tdRoute('company', $organization), ['company_id' => 'c1'])
        ->assertSessionHasErrors(['company_id' => 'Time Doctor could not be reached. Try again in a few minutes.']);

    expect(tdConnections($organization))->toBe(0)
        ->and(session()->has('time_doctor_pending_connect'))->toBeTrue();
    Log::shouldHaveReceived('warning')->withArgs(fn(string $message, array $context) => $message === 'Time Doctor connect failed'
        && $context['organization_id'] === $organization->id
        && $context['status'] === 503)->once();
});

test('a pending sign-in that lost its credentials asks to sign in again', function (): void {
    [$owner, $organization] = tdOwner();
    $pending                = Crypt::encryptString((string) json_encode([
        'organization_id' => $organization->id,
        'user_id'         => $owner->id,
        'created_at'      => now()->getTimestamp(),
        'email'           => 'boss@example.com',
    ]));

    actingAs($owner)
        ->withSession(['time_doctor_pending_connect' => $pending])
        ->post(tdRoute('company', $organization), ['company_id' => 'c1'])
        ->assertSessionHasErrors(['company_id' => 'Your Time Doctor sign-in expired. Enter your credentials again.']);

    expect(tdConnections($organization))->toBe(0);
});
