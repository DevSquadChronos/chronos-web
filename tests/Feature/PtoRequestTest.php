<?php

declare(strict_types = 1);

use App\Enums\PtoRequestStatus;
use App\Models\Organization;
use App\Models\PtoRequest;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\MassAssignmentException;

use function Pest\Laravel\assertDatabaseCount;

test('a request is stamped with the current organization and defaults to pending', function (): void {
    $organization = Organization::factory()->create();
    $member       = User::factory()->create();

    $request = $organization->run(fn() => PtoRequest::query()->create([
        'user_id'          => $member->id,
        'date'             => '2026-12-24',
        'expected_seconds' => 28800,
    ]));

    expect($request->organization_id)->toBe($organization->id)
        ->and($request->fresh()->status)->toBe(PtoRequestStatus::Pending)
        ->and($request->fresh()->decided_by)->toBeNull()
        ->and($request->fresh()->decided_at)->toBeNull();
});

test('organization_id is not mass assignable', function (): void {
    $organization = Organization::factory()->create();
    $other        = Organization::factory()->create();
    $member       = User::factory()->create();

    expect(fn() => $organization->run(fn() => PtoRequest::query()->create([
        'organization_id'  => $other->id,
        'user_id'          => $member->id,
        'date'             => '2026-12-24',
        'expected_seconds' => 28800,
    ])))->toThrow(MassAssignmentException::class, 'organization_id');

    assertDatabaseCount('pto_requests', 0);
});

test('a request is only visible inside its own organization', function (): void {
    $organization = Organization::factory()->create();
    $other        = Organization::factory()->create();

    $organization->run(fn() => PtoRequest::factory()->create());

    expect($organization->run(fn() => PtoRequest::query()->count()))->toBe(1)
        ->and($other->run(fn() => PtoRequest::query()->count()))->toBe(0);
});

test('attributes are cast to their types', function (): void {
    $organization = Organization::factory()->create();

    $request = $organization->run(fn() => PtoRequest::factory()->approved()->create(['date' => '2026-12-24']))->fresh();

    expect($request->date)->toBeInstanceOf(CarbonInterface::class)
        ->and($request->date->toDateString())->toBe('2026-12-24')
        ->and($request->expected_seconds)->toBeInt()
        ->and($request->status)->toBe(PtoRequestStatus::Approved)
        ->and($request->decided_at)->toBeInstanceOf(CarbonInterface::class);
});

test('relations resolve the member, the decider and the pto time entry', function (): void {
    $organization = Organization::factory()->create();
    $member       = User::factory()->create();
    $decider      = User::factory()->create();

    $request = $organization->run(function () use ($member, $decider) {
        $entry = TimeEntry::factory()->pto()->forUser($member->id)->create();

        return PtoRequest::factory()->approved()->create([
            'user_id'       => $member->id,
            'decided_by'    => $decider->id,
            'time_entry_id' => $entry->id,
        ]);
    });

    $organization->run(function () use ($request, $member, $decider): void {
        $fresh = PtoRequest::query()->findOrFail($request->id);

        expect($fresh->user->is($member))->toBeTrue()
            ->and($fresh->decider->is($decider))->toBeTrue()
            ->and($fresh->timeEntry->id)->toBe($request->time_entry_id);
    });
});

test('status helpers match exactly one status', function (PtoRequestStatus $status, bool $pending, bool $approved, bool $declined): void {
    $request = new PtoRequest(['status' => $status]);

    expect($request->isPending())->toBe($pending)
        ->and($request->isApproved())->toBe($approved)
        ->and($request->isDeclined())->toBe($declined);
})->with([
    'pending'   => [PtoRequestStatus::Pending, true, false, false],
    'approved'  => [PtoRequestStatus::Approved, false, true, false],
    'declined'  => [PtoRequestStatus::Declined, false, false, true],
    'cancelled' => [PtoRequestStatus::Cancelled, false, false, false],
]);

test('factory states produce consistent records', function (): void {
    $organization = Organization::factory()->create();

    [$pending, $approved, $declined, $cancelled] = $organization->run(fn() => [
        PtoRequest::factory()->pending()->create(),
        PtoRequest::factory()->approved()->create(),
        PtoRequest::factory()->declined()->create(),
        PtoRequest::factory()->cancelled()->create(),
    ]);

    expect($pending->status)->toBe(PtoRequestStatus::Pending)
        ->and($pending->decided_by)->toBeNull()
        ->and($pending->decided_at)->toBeNull()
        ->and($approved->status)->toBe(PtoRequestStatus::Approved)
        ->and($approved->decided_by)->not->toBeNull()
        ->and($approved->decided_at)->not->toBeNull()
        ->and($declined->status)->toBe(PtoRequestStatus::Declined)
        ->and($declined->decided_by)->not->toBeNull()
        ->and($declined->decided_at)->not->toBeNull()
        ->and($cancelled->status)->toBe(PtoRequestStatus::Cancelled)
        ->and($cancelled->decided_by)->toBeNull()
        ->and($cancelled->expected_seconds)->toBe(28800);
});
