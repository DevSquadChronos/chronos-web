<?php

declare(strict_types = 1);

use App\Enums\PtoRequestStatus;
use App\Enums\TimeEntrySource;
use App\Models\Organization;
use App\Models\PtoRequest;
use App\Models\TimeEntry;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

function approveTimeOffUrl(Organization $organization, PtoRequest $request): string
{
    return route('timeOff.approve', ['organization' => $organization->slug, 'ptoRequest' => $request->id]);
}

test('an approver approves a pending request and a purple pto entry is created at organization midnight, not requester midnight', function (): void {
    [$organization, $approver, $requester] = approvalFixture();
    $organization->update(['timezone' => 'America/Sao_Paulo']);
    $requester->update(['timezone' => 'Asia/Tokyo']);
    $request = $organization->run(fn() => PtoRequest::factory()->create([
        'user_id' => $requester->id, 'date' => '2026-12-07', 'expected_seconds' => 6 * 3600,
    ]));

    actingAs($approver)->post(approveTimeOffUrl($organization, $request))->assertRedirect();

    $organization->run(function () use ($request, $approver, $requester): void {
        $request->refresh();
        $entry = TimeEntry::query()->findOrFail($request->time_entry_id);

        expect($request->status)->toBe(PtoRequestStatus::Approved)
            ->and($request->decided_by)->toBe($approver->id)
            ->and($request->decided_at)->not->toBeNull()
            ->and($entry->source)->toBe(TimeEntrySource::Pto)
            ->and($entry->user_id)->toBe($requester->id)
            ->and($entry->project_id)->toBeNull()
            ->and($entry->started_at->toIso8601ZuluString())->toBe('2026-12-07T03:00:00Z')
            ->and((int) $entry->started_at->diffInSeconds($entry->ended_at))->toBe(6 * 3600);
    });
});

test('approving a multi-day period records one pto entry per day, each starting at organization midnight', function (): void {
    [$organization, $approver, $requester] = approvalFixture();
    $organization->update(['timezone' => 'America/Sao_Paulo']);
    $requester->update(['timezone' => 'Asia/Tokyo']);
    $batchId  = (string) Str::uuid();
    $requests = $organization->run(fn() => collect(['2026-12-07', '2026-12-08', '2026-12-09'])->map(fn(string $date) => PtoRequest::factory()->create([
        'user_id' => $requester->id, 'batch_id' => $batchId, 'date' => $date, 'expected_seconds' => 8 * 3600,
    ])));

    actingAs($approver)->post(approveTimeOffUrl($organization, $requests->first()))->assertRedirect();

    $organization->run(function () use ($requests): void {
        $entries = $requests->map(fn(PtoRequest $request) => TimeEntry::query()->findOrFail($request->fresh()->time_entry_id));

        expect($entries->pluck('id')->unique())->toHaveCount(3)
            ->and($entries->map(fn(TimeEntry $entry): string => $entry->started_at->toIso8601ZuluString())->all())
            ->toBe(['2026-12-07T03:00:00Z', '2026-12-08T03:00:00Z', '2026-12-09T03:00:00Z'])
            ->and($entries->every(fn(TimeEntry $entry): bool => (int) $entry->started_at->diffInSeconds($entry->ended_at) === 8 * 3600))->toBeTrue();
    });
});

test('a declined request can be approved later', function (): void {
    [$organization, $approver, $requester] = approvalFixture();
    $request                               = $organization->run(fn() => PtoRequest::factory()->declined()->create(['user_id' => $requester->id]));

    actingAs($approver)->post(approveTimeOffUrl($organization, $request))->assertRedirect();

    $organization->run(function () use ($request): void {
        $request->refresh();

        expect($request->status)->toBe(PtoRequestStatus::Approved)
            ->and($request->time_entry_id)->not->toBeNull();
    });
});

test('approving keeps time already tracked on that day', function (): void {
    [$organization, $approver, $requester] = approvalFixture();
    $request                               = $organization->run(fn() => PtoRequest::factory()->create(['user_id' => $requester->id, 'date' => '2026-12-07']));
    $tracked                               = $organization->run(fn() => TimeEntry::factory()->forUser($requester->id)->create([
        'started_at' => '2026-12-07 10:00:00', 'ended_at' => '2026-12-07 11:00:00',
    ]));

    actingAs($approver)->post(approveTimeOffUrl($organization, $request))->assertRedirect();

    $organization->run(function () use ($tracked): void {
        expect(TimeEntry::query()->count())->toBe(2)
            ->and($tracked->fresh()->ended_at->toIso8601ZuluString())->toBe('2026-12-07T11:00:00Z');
    });
});

test('approving is refused when the day already holds a pto entry', function (): void {
    [$organization, $approver, $requester] = approvalFixture();
    $request                               = $organization->run(fn() => PtoRequest::factory()->create(['user_id' => $requester->id, 'date' => '2026-12-07']));
    $organization->run(fn() => TimeEntry::factory()->pto()->forUser($requester->id)->create([
        'started_at' => '2026-12-07 09:00:00', 'ended_at' => '2026-12-07 17:00:00',
    ]));

    actingAs($approver)->post(approveTimeOffUrl($organization, $request))->assertSessionHasErrors('request');

    $organization->run(function () use ($request): void {
        expect($request->fresh()->status)->toBe(PtoRequestStatus::Pending)
            ->and(TimeEntry::query()->count())->toBe(1);
    });
});

test('approving a declined request is refused when a newer open request exists for the same day', function (string $newerState): void {
    [$organization, $approver, $requester] = approvalFixture();
    $declined                              = $organization->run(fn() => PtoRequest::factory()->declined()->create(['user_id' => $requester->id, 'date' => '2026-12-07']));
    $organization->run(fn() => PtoRequest::factory()->{$newerState}()->create(['user_id' => $requester->id, 'date' => '2026-12-07']));

    actingAs($approver)->post(approveTimeOffUrl($organization, $declined))->assertSessionHasErrors('request');

    $organization->run(function () use ($declined): void {
        expect($declined->fresh()->status)->toBe(PtoRequestStatus::Declined)
            ->and(TimeEntry::query()->count())->toBe(0);
    });
})->with(['pending', 'approved']);

test('approving works while the organization has requests turned off', function (): void {
    [$organization, $approver, $requester] = approvalFixture();
    $request                               = $organization->run(fn() => PtoRequest::factory()->create(['user_id' => $requester->id]));
    $organization->forceFill(['pto_requests_enabled' => false])->save();

    actingAs($approver)->post(approveTimeOffUrl($organization, $request))->assertRedirect();

    expect($organization->run(fn() => $request->fresh()->status))->toBe(PtoRequestStatus::Approved);
});

test('the approved entry is locked against edits and deletes', function (): void {
    [$organization, $approver, $requester] = approvalFixture();
    $request                               = $organization->run(fn() => PtoRequest::factory()->create(['user_id' => $requester->id]));
    actingAs($approver)->post(approveTimeOffUrl($organization, $request));
    $entry = $organization->run(fn() => TimeEntry::query()->findOrFail($request->fresh()->time_entry_id));

    expect($requester->can('update', $entry))->toBeFalse()
        ->and($requester->can('delete', $entry))->toBeFalse();
});

test('approving is forbidden', function (string $case): void {
    [$organization, $approver, $requester] = approvalFixture();
    $request                               = $organization->run(fn() => PtoRequest::factory()->{$case === 'approved' || $case === 'cancelled' ? $case : 'pending'}()->create(['user_id' => $requester->id]));

    $actor = match ($case) {
        'no permission' => $requester,
        'own request'   => $approver,
        default         => $approver,
    };

    if ($case === 'own request') {
        $request->update(['user_id' => $approver->id]);
    }

    $before = $organization->run(fn() => $request->fresh()->status);
    actingAs($actor)->post(approveTimeOffUrl($organization, $request))->assertForbidden();

    expect($organization->run(fn() => $request->fresh()->status))->toBe($before);
})->with(['no permission', 'own request']);

test('approving a request decided or withdrawn in the meantime says so instead of refusing access', function (string $state): void {
    [$organization, $approver, $requester] = approvalFixture();
    $request                               = $organization->run(fn() => PtoRequest::factory()->{$state}()->create(['user_id' => $requester->id]));

    actingAs($approver)->post(approveTimeOffUrl($organization, $request))
        ->assertRedirect()
        ->assertSessionHasErrors(['request' => 'This request has already been decided.']);

    expect($organization->run(fn() => $request->fresh()->status))->toBe($request->status);
})->with(['approved', 'cancelled']);

test('re-approving a declined request is refused when its hours no longer fit the balance', function (): void {
    [$organization, $approver, $requester] = approvalFixture();
    $organization->forceFill(['time_off_allowance_hours' => 16])->save();
    $declined = $organization->run(fn() => PtoRequest::factory()->declined()->create(['user_id' => $requester->id, 'date' => '2026-12-07', 'expected_seconds' => 8 * 3600]));
    $organization->run(fn() => PtoRequest::factory()->approved()->create(['user_id' => $requester->id, 'date' => '2026-12-14', 'expected_seconds' => 12 * 3600]));

    actingAs($approver)->post(approveTimeOffUrl($organization, $declined))
        ->assertSessionHasErrors(['request' => $requester->name . ' has 4h available for 2026, and this request asks for 8h.']);

    $organization->run(function () use ($declined): void {
        expect($declined->fresh()->status)->toBe(PtoRequestStatus::Declined)
            ->and(TimeEntry::query()->count())->toBe(0);
    });
});

test('re-approving a declined request within the balance works', function (): void {
    [$organization, $approver, $requester] = approvalFixture();
    $organization->forceFill(['time_off_allowance_hours' => 16])->save();
    $declined = $organization->run(fn() => PtoRequest::factory()->declined()->create(['user_id' => $requester->id, 'date' => '2026-12-07', 'expected_seconds' => 8 * 3600]));

    actingAs($approver)->post(approveTimeOffUrl($organization, $declined))->assertSessionHasNoErrors();

    expect($organization->run(fn() => $declined->fresh()->status))->toBe(PtoRequestStatus::Approved);
});

test('approving a pending request is not limited by the balance it already uses', function (): void {
    [$organization, $approver, $requester] = approvalFixture();
    $organization->forceFill(['time_off_allowance_hours' => 8])->save();
    $pending = $organization->run(fn() => PtoRequest::factory()->create(['user_id' => $requester->id, 'date' => '2026-12-07', 'expected_seconds' => 8 * 3600]));

    actingAs($approver)->post(approveTimeOffUrl($organization, $pending))->assertSessionHasNoErrors();

    expect($organization->run(fn() => $pending->fresh()->status))->toBe(PtoRequestStatus::Approved);
});

test('approving records the approver and today, tells who and when, and clears an earlier rejection reason', function (): void {
    $this->freezeSecond();
    [$organization, $approver, $requester] = approvalFixture();
    $request                               = $organization->run(fn() => PtoRequest::factory()->declined('Busy week')->create(['user_id' => $requester->id, 'date' => '2026-12-21']));

    actingAs($approver)->post(approveTimeOffUrl($organization, $request))
        ->assertRedirect()
        ->assertInertiaFlash('toast.message', 'Time off approved')
        ->assertInertiaFlash('toast.description', "{$requester->name} · Mon, Dec 21, 2026");

    $organization->run(function () use ($request, $approver): void {
        $request->refresh();

        expect($request->decided_by)->toBe($approver->id)
            ->and($request->decided_at->toIso8601String())->toBe(now()->toIso8601String())
            ->and($request->decision_reason)->toBeNull();
    });
});
