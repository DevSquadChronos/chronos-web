<?php

declare(strict_types = 1);

use App\Actions\TimeOff\ApprovePtoRequest;
use App\Actions\TimeOff\RequestPto;
use App\Actions\TimeOff\ResolvePtoBalance;
use App\Models\Organization;
use App\Models\PtoRequest;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use App\Support\PtoMemberLock;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-07T09:00:00Z'));
});

/** 8h working days (40h week). Dec 7 2026 is a Monday. @return array{Organization, User} */
function balanceFixture(?float $allowanceHours = 160.0): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $organization->forceFill(['expected_weekly_hours' => 40, 'time_off_allowance_hours' => $allowanceHours])->save();

    return [$organization, activeMemberOf($organization)];
}

/** @param list<string> $dates */
function requestBalanceTimeOff(Organization $organization, User $member, array $dates, ?float $hours = null): Illuminate\Testing\TestResponse
{
    return actingAs($member)->post(
        route('timeOff.store', ['organization' => $organization->slug]),
        ['dates' => $dates, 'hours' => $hours],
    );
}

/** @return array<string, mixed> the Inertia props of the member's time off page, read from the JSON visit */
function timeOffPageProps(Organization $organization, User $member): array
{
    $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => app(App\Http\Middleware\HandleInertiaRequests::class)->version(request())];

    return actingAs($member)->get(route('timeOff.index', ['organization' => $organization->slug]), $headers)->assertOk()->json('props');
}

function seedPtoSeconds(Organization $organization, User $member, string $state, string $date, int $hours): void
{
    $organization->run(fn() => PtoRequest::factory()->{$state}()->create([
        'user_id' => $member->id, 'date' => $date, 'expected_seconds' => $hours * 3600,
    ]));
}

function availableBalance(Organization $organization, User $member, int $year = 2026): ?int
{
    return $organization->run(fn() => app(ResolvePtoBalance::class)->handle($organization, $member, $year));
}

test('there is no balance without an allowance', function (): void {
    [$organization, $member] = balanceFixture(null);

    expect(availableBalance($organization, $member))->toBeNull();
});

test('available is the allowance minus approved and pending hours', function (): void {
    [$organization, $member] = balanceFixture(160);
    seedPtoSeconds($organization, $member, 'approved', '2026-12-14', 32);
    seedPtoSeconds($organization, $member, 'pending', '2026-12-21', 24);

    expect(availableBalance($organization, $member))->toBe(104 * 3600);
});

test('declined and cancelled requests give their hours back', function (): void {
    [$organization, $member] = balanceFixture(160);
    seedPtoSeconds($organization, $member, 'declined', '2026-12-14', 32);
    seedPtoSeconds($organization, $member, 'cancelled', '2026-12-21', 24);

    expect(availableBalance($organization, $member))->toBe(160 * 3600);
});

test('only the requested calendar year and member count', function (): void {
    [$organization, $member] = balanceFixture(160);
    $other                   = activeMemberOf($organization);
    seedPtoSeconds($organization, $member, 'approved', '2026-03-02', 40);
    seedPtoSeconds($organization, $member, 'approved', '2027-01-04', 16);
    seedPtoSeconds($organization, $other, 'approved', '2026-12-14', 100);

    expect(availableBalance($organization, $member, 2026))->toBe(120 * 3600)
        ->and(availableBalance($organization, $member, 2027))->toBe(144 * 3600);
});

test('available never goes below zero when the allowance is lowered under the used hours', function (): void {
    [$organization, $member] = balanceFixture(40);
    seedPtoSeconds($organization, $member, 'approved', '2026-12-14', 64);

    expect(availableBalance($organization, $member))->toBe(0);
});

test('the time off page exposes the balance for this and next year', function (): void {
    [$organization, $member] = balanceFixture(160);
    seedPtoSeconds($organization, $member, 'approved', '2026-12-14', 32);
    seedPtoSeconds($organization, $member, 'pending', '2026-12-21', 24);

    expect(timeOffPageProps($organization, $member)['balances'])->toBe([
        'allowanceSeconds' => 160 * 3600,
        'available'        => ['2026' => 104 * 3600, '2027' => 160 * 3600],
    ]);
});

test('the time off page has no balance without an allowance', function (): void {
    [$organization, $member] = balanceFixture(null);

    expect(timeOffPageProps($organization, $member)['balances'])->toBeNull();
});

test('a request within the balance is sent and lowers the balance', function (): void {
    [$organization, $member] = balanceFixture(160);
    seedPtoSeconds($organization, $member, 'approved', '2026-12-14', 32);
    seedPtoSeconds($organization, $member, 'pending', '2026-12-21', 24);

    requestBalanceTimeOff($organization, $member, ['2026-12-29', '2026-12-30', '2026-12-31'])->assertSessionHasNoErrors();

    expect(availableBalance($organization, $member))->toBe(80 * 3600);
});

test('a request over the balance is refused with advice', function (): void {
    [$organization, $member] = balanceFixture(160);
    seedPtoSeconds($organization, $member, 'approved', '2026-12-14', 154);

    requestBalanceTimeOff($organization, $member, ['2026-12-29', '2026-12-30'])
        ->assertSessionHasErrors(['dates' => 'You have 6h available and this asks for 16h. Pick fewer days, or switch to Part of day.']);

    expect($organization->run(fn() => PtoRequest::query()->where('user_id', $member->id)->count()))->toBe(1);
});

test('a request with nothing left is refused saying the year is used up', function (): void {
    [$organization, $member] = balanceFixture(16);
    seedPtoSeconds($organization, $member, 'approved', '2026-12-14', 16);

    requestBalanceTimeOff($organization, $member, ['2026-12-29'])
        ->assertSessionHasErrors(['dates' => "You've used all your time off for 2026. It resets on 1 Jan."]);
});

test('part of a day above the balance is refused and the balance itself is accepted', function (): void {
    [$organization, $member] = balanceFixture(160);
    seedPtoSeconds($organization, $member, 'approved', '2026-12-14', 155);

    requestBalanceTimeOff($organization, $member, ['2026-12-29'], 6)
        ->assertSessionHasErrors(['hours' => 'You have 5h available and this asks for 6h. Pick fewer hours.']);

    requestBalanceTimeOff($organization, $member, ['2026-12-29'], 5)->assertSessionHasNoErrors();

    expect(availableBalance($organization, $member))->toBe(0);
});

test('weekends add no hours to the request', function (): void {
    [$organization, $member] = balanceFixture(16);

    requestBalanceTimeOff($organization, $member, ['2026-12-11', '2026-12-12', '2026-12-13', '2026-12-14'])->assertSessionHasNoErrors();

    expect(availableBalance($organization, $member))->toBe(0);
});

test('a request spanning two years is checked against each year', function (): void {
    [$organization, $member] = balanceFixture(40);
    seedPtoSeconds($organization, $member, 'approved', '2027-01-11', 36);

    requestBalanceTimeOff($organization, $member, ['2026-12-31', '2027-01-01', '2027-01-04'])
        ->assertSessionHasErrors(['dates' => 'You have 4h available and this asks for 16h. Pick fewer days, or switch to Part of day.']);

    $other = activeMemberOf($organization);
    requestBalanceTimeOff($organization, $other, ['2026-12-31', '2027-01-01', '2027-01-04'])->assertSessionHasNoErrors();
});

test('a lowered allowance refuses new requests and leaves existing ones', function (): void {
    [$organization, $member] = balanceFixture(160);
    seedPtoSeconds($organization, $member, 'approved', '2026-12-14', 64);
    $organization->forceFill(['time_off_allowance_hours' => 40])->save();

    requestBalanceTimeOff($organization, $member, ['2026-12-29'])->assertSessionHasErrors('dates');

    expect($organization->run(fn() => PtoRequest::query()->where('user_id', $member->id)->count()))->toBe(1);
});

test('without an allowance nothing is limited', function (): void {
    [$organization, $member] = balanceFixture(null);

    requestBalanceTimeOff($organization, $member, ['2026-12-29', '2026-12-30', '2026-12-31'])->assertSessionHasNoErrors();
});

test('two requests together cannot exceed the balance', function (): void {
    [$organization, $member] = balanceFixture(16);

    requestBalanceTimeOff($organization, $member, ['2026-12-29', '2026-12-30'])->assertSessionHasNoErrors();
    requestBalanceTimeOff($organization, $member, ['2026-12-31'])->assertSessionHasErrors('dates');
});

test('a request waits for the member lock and is refused when it never frees up', function (): void {
    $this->travelBack();
    config(['pto.lock_wait_seconds' => 0]);

    [$organization, $member] = balanceFixture(160);

    $attempt = fn() => PtoMemberLock::run($organization->id, $member->id, fn() => $organization->run(
        fn() => app(RequestPto::class)->handle($organization, $member, ['2026-12-29']),
    ));

    expect($attempt)->toThrow(LockTimeoutException::class)
        ->and($organization->run(fn() => PtoRequest::query()->where('user_id', $member->id)->count()))->toBe(0);
});

test('the member lock does not hold back other members', function (): void {
    $this->travelBack();

    [$organization, $member] = balanceFixture(160);
    $other                   = activeMemberOf($organization);

    $created = PtoMemberLock::run($organization->id, $member->id, fn() => $organization->run(
        fn() => app(RequestPto::class)->handle($organization, $other, ['2026-12-29']),
    ));

    expect($created)->toHaveCount(1);
});

test('re-approving a declined request waits for the member lock', function (): void {
    $this->travelBack();
    config(['pto.lock_wait_seconds' => 0]);

    [$organization, $member] = balanceFixture(160);
    $approver                = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $declined                = $organization->run(fn() => PtoRequest::factory()->declined()->create([
        'user_id' => $member->id, 'date' => '2026-12-29', 'expected_seconds' => 8 * 3600,
    ]));

    $attempt = fn() => PtoMemberLock::run($organization->id, $member->id, fn() => $organization->run(
        fn() => app(ApprovePtoRequest::class)->handle($declined, $approver),
    ));

    expect($attempt)->toThrow(LockTimeoutException::class)
        ->and($organization->run(fn() => $declined->fresh()->isDeclined()))->toBeTrue();
});
