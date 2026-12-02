<?php

declare(strict_types = 1);

use App\Models\Activity;
use App\Models\Organization;
use App\Models\OrganizationApiKey;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    $this->organization = Organization::factory()->create();
    $this->member       = activeMemberOf($this->organization);
    $this->key          = OrganizationApiKey::generateKey();

    $this->organization->run(fn() => OrganizationApiKey::factory()->withKey($this->key)->create());
});

/** @param array<string, mixed> $query */
function externalApiStats(array $query): TestResponse
{
    return test()->withHeaders(['Authorization' => 'Bearer ' . test()->key])
        ->getJson(route('api.external.stats.total', $query));
}

/** @return array<string, mixed> */
function statsDay(User $member): array
{
    return ['from' => '2026-11-03T00:00:00.000Z', 'to' => '2026-11-04T00:00:00.000Z', 'user_id' => $member->id];
}

function statsEntry(User $member, string $startedAt, int $seconds): void
{
    test()->organization->run(function () use ($member, $startedAt, $seconds): void {
        $started = CarbonImmutable::parse($startedAt);

        TimeEntry::factory()->forUser($member->id)->create([
            'started_at'       => $started,
            'ended_at'         => $started->addSeconds($seconds),
            'captured_seconds' => $seconds,
            'tracked_seconds'  => $seconds,
        ]);
    });
}

function idleMinutes(User $member, string $from, int $minutes): void
{
    test()->organization->run(function () use ($member, $from, $minutes): void {
        $session = TrackingSession::factory()->startedBy($member)->create();
        $start   = CarbonImmutable::parse($from);

        foreach (range(0, $minutes - 1) as $minute) {
            Activity::factory()->forSession($session)->idle()->at($start->addMinutes($minute))->create();
        }

        Activity::factory()->forSession($session)->active()->at($start->addMinutes($minutes))->create();
    });
}

test('a day with 8 hours tracked and 2 idle reports a quarter idle', function (): void {
    statsEntry($this->member, '2026-11-03T11:00:00Z', 8 * 3600);
    idleMinutes($this->member, '2026-11-03T12:00:00Z', 120);

    externalApiStats(statsDay($this->member))
        ->assertOk()
        ->assertExactJson(['data' => [
            'user_id'         => $this->member->id,
            'total_mins'      => 480,
            'idle_mins'       => 120,
            'idle_mins_ratio' => 0.25,
        ]]);
});

test('totals are unchanged in a non-UTC organization', function (): void {
    $this->organization->update(['timezone' => 'Asia/Tokyo']);
    statsEntry($this->member, '2026-11-03T11:00:00Z', 8 * 3600);
    idleMinutes($this->member, '2026-11-03T12:00:00Z', 120);

    externalApiStats(statsDay($this->member))
        ->assertOk()
        ->assertExactJson(['data' => [
            'user_id'         => $this->member->id,
            'total_mins'      => 480,
            'idle_mins'       => 120,
            'idle_mins_ratio' => 0.25,
        ]]);
});

test('a day without time reports zeros', function (): void {
    externalApiStats(statsDay($this->member))
        ->assertOk()
        ->assertExactJson(['data' => [
            'user_id'         => $this->member->id,
            'total_mins'      => 0,
            'idle_mins'       => 0,
            'idle_mins_ratio' => 0,
        ]]);
});

test('idle is capped at the tracked total', function (): void {
    $this->organization->run(fn() => TimeEntry::factory()->forUser($this->member->id)->create([
        'started_at'       => CarbonImmutable::parse('2026-11-03T11:00:00Z'),
        'ended_at'         => CarbonImmutable::parse('2026-11-03T12:00:00Z'),
        'captured_seconds' => 30 * 60,
        'tracked_seconds'  => 30 * 60,
    ]));
    idleMinutes($this->member, '2026-11-03T11:00:00Z', 45);

    externalApiStats(statsDay($this->member))
        ->assertJsonPath('data.total_mins', 30)
        ->assertJsonPath('data.idle_mins', 30)
        ->assertJsonPath('data.idle_mins_ratio', 1);
});

test('the ratio is rounded to four decimals', function (): void {
    statsEntry($this->member, '2026-11-03T11:00:00Z', 3 * 3600);
    idleMinutes($this->member, '2026-11-03T12:00:00Z', 1);

    externalApiStats(statsDay($this->member))->assertJsonPath('data.idle_mins_ratio', 0.0056);
});

test('a running entry and its idle time are left out', function (): void {
    statsEntry($this->member, '2026-11-03T08:00:00Z', 2 * 3600);
    $this->organization->run(fn() => TimeEntry::factory()->forUser($this->member->id)->create([
        'started_at'       => CarbonImmutable::parse('2026-11-03T12:00:00Z'),
        'ended_at'         => null,
        'captured_seconds' => 0,
        'tracked_seconds'  => 0,
    ]));
    idleMinutes($this->member, '2026-11-03T13:00:00Z', 30);

    $this->travelTo(CarbonImmutable::parse('2026-11-03T16:00:00Z'));

    externalApiStats(statsDay($this->member))
        ->assertOk()
        ->assertExactJson(['data' => [
            'user_id'         => $this->member->id,
            'total_mins'      => 120,
            'idle_mins'       => 0,
            'idle_mins_ratio' => 0,
        ]]);
});

test('an invalid query is refused', function (array $query, string $field): void {
    $outsider = activeMemberOf(Organization::factory()->create());

    $query = array_map(fn($value) => $value === 'outsider' ? $outsider->id : $value, $query);

    externalApiStats($query)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'missing member'       => [['from' => '2026-11-03T00:00:00Z', 'to' => '2026-11-04T00:00:00Z'], 'user_id'],
    'another organization' => [['from' => '2026-11-03T00:00:00Z', 'to' => '2026-11-04T00:00:00Z', 'user_id' => 'outsider'], 'user_id'],
    'more than 31 days'    => [['from' => '2026-10-01T00:00:00Z', 'to' => '2026-11-01T00:00:01Z', 'user_id' => 1], 'to'],
    'to not after from'    => [['from' => '2026-11-03T00:00:00Z', 'to' => '2026-11-03T00:00:00Z', 'user_id' => 1], 'to'],
]);
