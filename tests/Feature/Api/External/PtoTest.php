<?php

declare(strict_types = 1);

use App\Enums\TimeEntryAdjustmentAction;
use App\Enums\TimeEntrySource;
use App\Events\TimeEntryChanged;
use App\Models\Organization;
use App\Models\OrganizationApiKey;
use App\Models\PtoRequest;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    $this->organization = Organization::factory()->create();
    $this->admin        = activeMemberOf($this->organization);
    $this->member       = activeMemberOf($this->organization);
    $this->key          = OrganizationApiKey::generateKey();

    $this->organization->run(fn() => OrganizationApiKey::factory()->withKey($this->key)->create(['connected_by_user_id' => $this->admin->id]));
});

/** @param array<string, mixed> $overrides */
function addPto(array $overrides = []): TestResponse
{
    return test()->withHeaders(['Authorization' => 'Bearer ' . test()->key])
        ->postJson(route('api.external.activity.pto'), [
            'user_id' => test()->member->id,
            'start'   => '2026-11-04T06:00:00.000Z',
            'end'     => '2026-11-04T14:00:00.000Z',
            'reason'  => 'PTO - Christmas',
            ...$overrides,
        ]);
}

function ptoEntry(User $member, string $startedAt, ?string $endedAt): TimeEntry
{
    return test()->organization->run(function () use ($member, $startedAt, $endedAt): TimeEntry {
        $started = CarbonImmutable::parse($startedAt);
        $ended   = $endedAt === null ? null : CarbonImmutable::parse($endedAt);
        $seconds = $ended instanceof CarbonImmutable ? (int) $started->diffInSeconds($ended) : 0;

        return TimeEntry::factory()->forUser($member->id)->create([
            'started_at'       => $started,
            'ended_at'         => $ended,
            'captured_seconds' => $seconds,
            'tracked_seconds'  => $seconds,
        ]);
    });
}

/** @return array<int, array{0: string, 1: ?string, 2: string}> */
function memberIntervals(User $member): array
{
    return test()->organization->run(fn() => TimeEntry::query()
        ->where('user_id', $member->id)
        ->orderBy('started_at')
        ->get()
        ->map(fn(TimeEntry $entry): array => [
            $entry->started_at->toIso8601ZuluString(),
            $entry->ended_at?->toIso8601ZuluString(),
            $entry->source->value,
        ])
        ->all());
}

test('a pto is created without a project and returned', function (): void {
    $response = addPto()->assertCreated();

    $entry = $this->organization->run(fn() => TimeEntry::query()->sole());

    $response->assertExactJson(['data' => [
        'id'      => $entry->id,
        'user_id' => $this->member->id,
        'start'   => '2026-11-04T06:00:00.000Z',
        'end'     => '2026-11-04T14:00:00.000Z',
        'seconds' => 8 * 3600,
        'source'  => 'pto',
        'project' => null,
        'task'    => null,
        'reason'  => 'PTO - Christmas',
    ]]);

    expect($entry->source)->toBe(TimeEntrySource::Pto)
        ->and($entry->project_id)->toBeNull()
        ->and($entry->manually_adjusted_at)->not->toBeNull();
});

test('a pto is still created when the organization does not allow pto requests', function (): void {
    $this->organization->pto_requests_enabled = false;
    $this->organization->save();

    addPto()->assertCreated();

    expect($this->organization->run(fn() => TimeEntry::query()->sole()->source))->toBe(TimeEntrySource::Pto);
});

test('a pto never creates an approval request', function (): void {
    addPto()->assertCreated();

    expect($this->organization->run(fn() => PtoRequest::query()->count()))->toBe(0);
});

test('the pto overwrites the finished time it overlaps and leaves the rest alone', function (): void {
    ptoEntry($this->member, '2026-11-04T04:00:00Z', '2026-11-04T07:00:00Z');
    ptoEntry($this->member, '2026-11-04T09:00:00Z', '2026-11-04T11:00:00Z');
    ptoEntry($this->member, '2026-11-04T13:00:00Z', '2026-11-04T15:00:00Z');
    ptoEntry($this->member, '2026-11-04T16:00:00Z', '2026-11-04T17:00:00Z');

    addPto()->assertCreated();

    expect(memberIntervals($this->member))->toBe([
        ['2026-11-04T04:00:00Z', '2026-11-04T06:00:00Z', 'manual'],
        ['2026-11-04T06:00:00Z', '2026-11-04T14:00:00Z', 'pto'],
        ['2026-11-04T14:00:00Z', '2026-11-04T15:00:00Z', 'manual'],
        ['2026-11-04T16:00:00Z', '2026-11-04T17:00:00Z', 'tracked'],
    ]);
});

test('the pto splits an entry that spans it', function (): void {
    ptoEntry($this->member, '2026-11-04T05:00:00Z', '2026-11-04T15:00:00Z');

    addPto()->assertCreated();

    expect(memberIntervals($this->member))->toBe([
        ['2026-11-04T05:00:00Z', '2026-11-04T06:00:00Z', 'manual'],
        ['2026-11-04T06:00:00Z', '2026-11-04T14:00:00Z', 'pto'],
        ['2026-11-04T14:00:00Z', '2026-11-04T15:00:00Z', 'tracked'],
    ]);
});

test('a pto overlapping a running entry is refused and stores nothing', function (): void {
    $running = ptoEntry($this->member, '2026-11-04T10:00:00Z', null);

    addPto()
        ->assertConflict()
        ->assertExactJson([
            'message' => "{$this->member->name} has a timer running since 2026-11-04T10:00:00Z that overlaps the PTO.",
            'code'    => 'running_entry_overlaps',
        ]);

    $this->organization->run(fn() => expect(TimeEntry::query()->count())->toBe(1)
        ->and($running->fresh()->ended_at)->toBeNull()
        ->and($running->fresh()->started_at->toIso8601ZuluString())->toBe('2026-11-04T10:00:00Z'));
});

test('a running entry does not block a pto that starts later', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-04T12:00:00Z'));
    ptoEntry($this->member, '2026-11-04T10:00:00Z', null);

    addPto(['start' => '2026-12-24T11:00:00.000Z', 'end' => '2026-12-24T19:00:00.000Z'])->assertCreated();
});

test('a running entry that starts after the pto ends does not block it', function (): void {
    ptoEntry($this->member, '2026-11-04T14:00:00Z', null);

    addPto()->assertCreated();
});

test('a second pto on the same local day is refused and stores nothing', function (): void {
    addPto()->assertCreated();

    addPto(['start' => '2026-11-04T15:00:00.000Z', 'end' => '2026-11-04T16:00:00.000Z', 'reason' => 'Again'])
        ->assertConflict()
        ->assertExactJson(['message' => "{$this->member->name} already has a PTO on 2026-11-04."]);

    $this->organization->run(fn() => expect(TimeEntry::query()->count())->toBe(1));
});

test('a pto on another day is accepted', function (): void {
    addPto()->assertCreated();

    addPto(['start' => '2026-11-05T06:00:00.000Z', 'end' => '2026-11-05T14:00:00.000Z'])->assertCreated();
});

test('the duplicate check uses the organization local day', function (): void {
    $this->organization->update(['timezone' => 'America/Denver']);
    $this->member->update(['timezone' => 'Asia/Tokyo']);

    addPto(['start' => '2026-11-04T07:00:00.000Z', 'end' => '2026-11-04T15:00:00.000Z'])->assertCreated();

    addPto(['start' => '2026-11-04T08:00:00.000Z', 'end' => '2026-11-04T09:00:00.000Z'])->assertConflict();
    addPto(['start' => '2026-11-04T06:00:00.000Z', 'end' => '2026-11-04T06:30:00.000Z'])->assertCreated();
    addPto(['start' => '2026-11-04T05:00:00.000Z', 'end' => '2026-11-04T05:30:00.000Z'])
        ->assertConflict()
        ->assertJsonPath('message', "{$this->member->name} already has a PTO on 2026-11-03.");
});

test('the member timezone does not move the pto day', function (): void {
    $this->member->update(['timezone' => 'America/Denver']);

    addPto(['start' => '2026-11-04T07:00:00.000Z', 'end' => '2026-11-04T15:00:00.000Z'])->assertCreated();

    addPto(['start' => '2026-11-04T05:00:00.000Z', 'end' => '2026-11-04T05:30:00.000Z'])
        ->assertConflict()
        ->assertJsonPath('message', "{$this->member->name} already has a PTO on 2026-11-04.");
});

test('the adjustment records the connecting admin and the reason', function (): void {
    addPto()->assertCreated();

    $adjustment = $this->organization->run(fn() => TimeEntryAdjustment::query()->sole());

    expect($adjustment->user_id)->toBe($this->admin->id)
        ->and($adjustment->action)->toBe(TimeEntryAdjustmentAction::Created)
        ->and($adjustment->reason)->toBe('PTO - Christmas');
});

test('the member is told the entries changed', function (): void {
    Event::fake([TimeEntryChanged::class]);

    addPto()->assertCreated();

    Event::assertDispatched(TimeEntryChanged::class, fn(TimeEntryChanged $event) => $event->userId === $this->member->id
        && $event->organizationSlug === $this->organization->slug
        && $event->action === TimeEntryAdjustmentAction::Created);
});

test('a deactivated member can get a pto', function (): void {
    $this->organization->users()->updateExistingPivot($this->member->id, ['deactivated_at' => now()]);

    addPto()->assertCreated();
});

test('an invalid pto is refused', function (array $overrides, string $field): void {
    $outsider = activeMemberOf(Organization::factory()->create());

    $overrides = array_map(fn($value) => $value === 'outsider' ? $outsider->id : $value, $overrides);

    addPto($overrides)->assertUnprocessable()->assertJsonValidationErrors($field);

    $this->organization->run(fn() => expect(TimeEntry::query()->count())->toBe(0));
})->with([
    'end not after start'  => [['end' => '2026-11-04T06:00:00.000Z'], 'end'],
    'longer than 24 hours' => [['end' => '2026-11-05T06:00:01.000Z'], 'end'],
    'missing reason'       => [['reason' => null], 'reason'],
    'reason too long'      => [['reason' => str_repeat('a', 501)], 'reason'],
    'not an instant'       => [['start' => '2026-11-04'], 'start'],
    'another organization' => [['user_id' => 'outsider'], 'user_id'],
    'missing member'       => [['user_id' => null], 'user_id'],
]);

test('adding a pto holds the lock shared with the web approval while the entry is inserted', function (): void {
    $heldOnInsert = null;

    DB::listen(function ($query) use (&$heldOnInsert): void {
        if (str_contains($query->sql, 'insert into `time_entries`') && $heldOnInsert === null) {
            $heldOnInsert = !Cache::lock("pto-day:{$this->organization->id}:{$this->member->id}:2026-11-04", 1)->get();
        }
    });

    addPto()->assertCreated();

    expect($heldOnInsert)->toBeTrue();
});
