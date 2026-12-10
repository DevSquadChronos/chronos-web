<?php

declare(strict_types = 1);

use App\Enums\PtoRequestStatus;
use App\Events\PtoRequested;
use App\Models\Organization;
use App\Models\PtoRequest;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

use function Pest\Laravel\actingAs;

/** The dates these tests request are fixed, so the clock stays before them. */
beforeEach(fn() => $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00:00')));

/** 2026-12-07 is a Monday. */
const MONDAY = '2026-12-07';

/** @return array{Organization, User} */
function timeOffFixture(): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $organization->update(['expected_weekly_hours' => 40]);

    return [$organization, activeMemberOf($organization)];
}

/** @param list<string> $dates */
function requestTimeOff(Organization $organization, User $member, array $dates): Illuminate\Testing\TestResponse
{
    return actingAs($member)->post(route('timeOff.store', ['organization' => $organization->slug]), ['dates' => $dates]);
}

function ptoRequestsOf(Organization $organization, User $member): Illuminate\Support\Collection
{
    return $organization->run(fn() => PtoRequest::query()->where('user_id', $member->id)->orderBy('date')->get());
}

test('a member requests a single day', function (): void {
    [$organization, $member] = timeOffFixture();

    requestTimeOff($organization, $member, [MONDAY])->assertRedirect()->assertSessionHasNoErrors();

    $requests = ptoRequestsOf($organization, $member);

    expect($requests)->toHaveCount(1)
        ->and($requests[0]->date->toDateString())->toBe(MONDAY)
        ->and($requests[0]->status)->toBe(PtoRequestStatus::Pending)
        ->and($requests[0]->expected_seconds)->toBe(28800);
});

test('several days become one request each', function (): void {
    [$organization, $member] = timeOffFixture();

    requestTimeOff($organization, $member, [MONDAY, '2026-12-08', '2026-12-09'])->assertSessionHasNoErrors();

    expect(ptoRequestsOf($organization, $member)->pluck('date')->map->toDateString()->all())
        ->toBe([MONDAY, '2026-12-08', '2026-12-09']);
});

test('the expected hours follow the member override', function (): void {
    [$organization, $member] = timeOffFixture();
    $organization->users()->updateExistingPivot($member->id, ['expected_weekly_hours' => 20]);

    requestTimeOff($organization, $member, [MONDAY])->assertSessionHasNoErrors();

    expect(ptoRequestsOf($organization, $member)[0]->expected_seconds)->toBe(14400);
});

test('weekend days inside a period are skipped without adding hours', function (): void {
    [$organization, $member] = timeOffFixture();

    requestTimeOff($organization, $member, [MONDAY, '2026-12-12', '2026-12-13', '2026-12-14'])
        ->assertSessionHasNoErrors();

    expect(ptoRequestsOf($organization, $member)->pluck('date')->map->toDateString()->all())
        ->toBe([MONDAY, '2026-12-14']);
});

test('a selection with only weekend days is refused and nothing is created', function (): void {
    [$organization, $member] = timeOffFixture();

    requestTimeOff($organization, $member, ['2026-12-12', '2026-12-13'])
        ->assertSessionHasErrors(['dates' => 'No working hours are expected on the selected days, so there is nothing to take off.']);

    expect(ptoRequestsOf($organization, $member))->toBeEmpty();
});

test('a single day can ask for part of its expected hours', function (): void {
    [$organization, $member] = timeOffFixture();

    actingAs($member)
        ->post(route('timeOff.store', ['organization' => $organization->slug]), ['dates' => [MONDAY], 'hours' => 3])
        ->assertSessionHasNoErrors();

    $request = ptoRequestsOf($organization, $member)[0];

    expect($request->expected_seconds)->toBe(3 * 3600)
        ->and($request->part_of_day)->toBeTrue();
});

test('asking for all of the expected hours as part of a day is a full day', function (): void {
    [$organization, $member] = timeOffFixture();

    actingAs($member)
        ->post(route('timeOff.store', ['organization' => $organization->slug]), ['dates' => [MONDAY], 'hours' => 8])
        ->assertSessionHasNoErrors();

    $request = ptoRequestsOf($organization, $member)[0];

    expect($request->expected_seconds)->toBe(8 * 3600)
        ->and($request->part_of_day)->toBeFalse();
});

test('part of a day is asked in whole hours from 1h to 8h', function (float | int $hours): void {
    [$organization, $member] = timeOffFixture();

    actingAs($member)
        ->post(route('timeOff.store', ['organization' => $organization->slug]), ['dates' => [MONDAY], 'hours' => $hours])
        ->assertSessionHasErrors('hours');

    expect(ptoRequestsOf($organization, $member))->toBeEmpty();
})->with([
    'half an hour' => [0.5],
    'a fraction'   => [2.5],
    'zero'         => [0],
    'over 8h'      => [9],
]);

test('hours above the expected day are refused', function (): void {
    [$organization, $member] = timeOffFixture();
    $organization->users()->updateExistingPivot($member->id, ['expected_weekly_hours' => 20]);

    actingAs($member)
        ->post(route('timeOff.store', ['organization' => $organization->slug]), ['dates' => [MONDAY], 'hours' => 6])
        ->assertSessionHasErrors(['hours' => 'You can take at most 4 hours off on Mon, Dec 7, 2026.']);

    expect(ptoRequestsOf($organization, $member))->toBeEmpty();
});

test('hours are refused when several days are requested', function (): void {
    [$organization, $member] = timeOffFixture();

    actingAs($member)
        ->post(route('timeOff.store', ['organization' => $organization->slug]), ['dates' => [MONDAY, '2026-12-08'], 'hours' => 2])
        ->assertSessionHasErrors(['hours' => 'Hours can only be set when requesting a single day.']);

    expect(ptoRequestsOf($organization, $member))->toBeEmpty();
});

test('a day with live requests is refused', function (PtoRequestStatus $status): void {
    [$organization, $member] = timeOffFixture();
    $organization->run(fn() => PtoRequest::factory()->create(['user_id' => $member->id, 'date' => MONDAY, 'status' => $status]));

    requestTimeOff($organization, $member, ['2026-12-08', MONDAY])
        ->assertSessionHasErrors(['dates.1' => 'You already requested Mon, Dec 7, 2026 off.']);

    expect(ptoRequestsOf($organization, $member))->toHaveCount(1);
})->with([PtoRequestStatus::Pending, PtoRequestStatus::Approved]);

test('days already requested are grouped into one message', function (): void {
    [$organization, $member] = timeOffFixture();
    $organization->run(function () use ($member): void {
        foreach (['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-11'] as $date) {
            PtoRequest::factory()->create(['user_id' => $member->id, 'date' => $date, 'status' => PtoRequestStatus::Pending]);
        }
    });

    $response = requestTimeOff($organization, $member, ['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11']);

    $response->assertSessionHasErrors(['dates.0' => 'You already requested Dec 7, 2026 – Dec 9, 2026 and Fri, Dec 11, 2026 off.']);
    expect(session('errors')->keys())->toBe(['dates.0'])
        ->and(ptoRequestsOf($organization, $member))->toHaveCount(4);
});

test('declined and cancelled requests do not block a new one', function (PtoRequestStatus $status): void {
    [$organization, $member] = timeOffFixture();
    $organization->run(fn() => PtoRequest::factory()->create(['user_id' => $member->id, 'date' => MONDAY, 'status' => $status]));

    requestTimeOff($organization, $member, [MONDAY])->assertSessionHasNoErrors();

    expect(ptoRequestsOf($organization, $member))->toHaveCount(2);
})->with([PtoRequestStatus::Declined, PtoRequestStatus::Cancelled]);

test('a day that already has a PTO entry in the organization timezone is refused', function (): void {
    [$organization, $member] = timeOffFixture();
    $organization->update(['timezone' => 'America/Sao_Paulo']);
    $member->update(['timezone' => 'Asia/Tokyo']);

    // 2026-12-08 01:00 UTC is still Monday 2026-12-07 22:00 in Sao Paulo.
    $organization->run(fn() => TimeEntry::factory()->pto()->create([
        'user_id'    => $member->id,
        'started_at' => '2026-12-08 01:00:00',
        'ended_at'   => '2026-12-08 09:00:00',
    ]));

    requestTimeOff($organization, $member, ['2026-12-08'])->assertSessionHasNoErrors();
    requestTimeOff($organization, $member, [MONDAY])
        ->assertSessionHasErrors(['dates.0' => 'Mon, Dec 7, 2026 is already recorded as time off.']);

    expect(ptoRequestsOf($organization, $member))->toHaveCount(1);
});

test('one bad day refuses the whole batch', function (): void {
    [$organization, $member] = timeOffFixture();
    $organization->run(fn() => PtoRequest::factory()->approved()->create(['user_id' => $member->id, 'date' => '2026-12-09']));

    requestTimeOff($organization, $member, [MONDAY, '2026-12-08', '2026-12-09'])->assertSessionHasErrors(['dates.2']);

    expect(ptoRequestsOf($organization, $member))->toHaveCount(1);
});

test('a day more than a year away or in the past is refused', function (): void {
    [$organization, $member] = timeOffFixture();
    $far                     = now()->addYear()->addDays(10)->next('Monday')->toDateString();
    $past                    = now()->subMonths(2)->previousWeekday()->toDateString();

    requestTimeOff($organization, $member, [$far])->assertSessionHasErrors(['dates.0']);
    requestTimeOff($organization, $member, [$past])->assertSessionHasErrors(['dates.0']);

    expect(ptoRequestsOf($organization, $member))->toBeEmpty();
});

test('a member whose weekly hours are zero cannot request any day', function (): void {
    [$organization, $member] = timeOffFixture();
    $organization->users()->updateExistingPivot($member->id, ['expected_weekly_hours' => 0]);

    requestTimeOff($organization, $member, [MONDAY])->assertSessionHasErrors(['dates']);
});

test('requests are refused when the organization turned them off', function (): void {
    [$organization, $member] = timeOffFixture();
    $organization->forceFill(['pto_requests_enabled' => false])->save();

    requestTimeOff($organization, $member, [MONDAY])->assertForbidden();

    expect(ptoRequestsOf($organization, $member))->toBeEmpty();
});

test('the dates are validated', function (array $payload, string $errorKey): void {
    [$organization, $member] = timeOffFixture();

    actingAs($member)->post(route('timeOff.store', ['organization' => $organization->slug]), $payload)
        ->assertSessionHasErrors($errorKey);

    expect(ptoRequestsOf($organization, $member))->toBeEmpty();
})->with([
    'missing'    => [[], 'dates'],
    'empty'      => [['dates' => []], 'dates'],
    'bad format' => [['dates' => ['07/12/2026']], 'dates.0'],
    'duplicates' => [['dates' => [MONDAY, MONDAY]], 'dates.0'],
    'too many'   => [['dates' => array_map(fn(int $i): string => now()->addDays($i)->toDateString(), range(1, 32))], 'dates'],
]);

test('PtoRequested is dispatched once per created request', function (): void {
    [$organization, $member] = timeOffFixture();
    Event::fake([PtoRequested::class]);

    requestTimeOff($organization, $member, [MONDAY, '2026-12-08']);

    Event::assertDispatchedTimes(PtoRequested::class, 2);
});

test('a refused batch dispatches nothing', function (): void {
    [$organization, $member] = timeOffFixture();
    Event::fake([PtoRequested::class]);

    requestTimeOff($organization, $member, [MONDAY, '2028-01-03']);

    Event::assertNotDispatched(PtoRequested::class);
    expect(DB::table('pto_requests')->count())->toBe(0);
});

test('picking 29 to 31 Dec as full days sends one pending request of 3 days and 24h', function (): void {
    [$organization, $member] = timeOffFixture();

    requestTimeOff($organization, $member, ['2026-12-29', '2026-12-30', '2026-12-31'])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Request sent');

    $owner = $organization->users()->whereKeyNot($member->id)->sole();

    expect(data_get(session()->get(Inertia\Support\SessionKey::FLASH_DATA), 'toast.description'))
        ->toBe("Tue, Dec 29, 2026 – Thu, Dec 31, 2026 · {$owner->name} reviews it next.");

    $requests = ptoRequestsOf($organization, $member);

    expect($requests)->toHaveCount(3)
        ->and($requests->pluck('batch_id')->unique())->toHaveCount(1)
        ->and($requests->pluck('status')->unique()->all())->toBe([PtoRequestStatus::Pending])
        ->and($requests->sum('expected_seconds'))->toBe(24 * 3600);
});

test('the sent toast names the period first day to last, whatever order the days came in', function (): void {
    [$organization, $member] = timeOffFixture();
    activeMemberOf($organization, App\Support\DefaultOrganizationRoles::MANAGER);

    requestTimeOff($organization, $member, ['2026-12-31', '2026-12-29'])->assertSessionHasNoErrors();

    expect(data_get(session()->get(Inertia\Support\SessionKey::FLASH_DATA), 'toast.description'))
        ->toBe('Tue, Dec 29, 2026 – Thu, Dec 31, 2026 · Your approvers review it next.');
});

test('the sent toast names only the period when nobody can approve it', function (): void {
    [$organization, $member] = timeOffFixture();
    DB::table('role_permissions')->where('permission', App\Enums\OrganizationPermission::ApproveTimeOff->value)->delete();

    requestTimeOff($organization, $member, ['2026-12-29'])->assertSessionHasNoErrors();

    expect(data_get(session()->get(Inertia\Support\SessionKey::FLASH_DATA), 'toast.description'))->toBe('Tue, Dec 29, 2026');
});
