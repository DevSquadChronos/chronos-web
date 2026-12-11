<?php

declare(strict_types = 1);

use App\Enums\PtoRequestStatus;
use App\Models\Organization;
use App\Models\PtoRequest;
use App\Models\TimeEntry;

use function Pest\Laravel\actingAs;

function declineTimeOffUrl(Organization $organization, PtoRequest $request): string
{
    return route('timeOff.decline', ['organization' => $organization->slug, 'ptoRequest' => $request->id]);
}

test('an approver declines a pending request without creating an entry', function (): void {
    [$organization, $approver, $requester] = approvalFixture();
    $request                               = $organization->run(fn() => PtoRequest::factory()->create(['user_id' => $requester->id]));

    actingAs($approver)->post(declineTimeOffUrl($organization, $request))->assertRedirect();

    $organization->run(function () use ($request, $approver): void {
        $request->refresh();

        expect($request->status)->toBe(PtoRequestStatus::Declined)
            ->and($request->decided_by)->toBe($approver->id)
            ->and($request->decided_at)->not->toBeNull()
            ->and($request->time_entry_id)->toBeNull()
            ->and(TimeEntry::query()->count())->toBe(0);
    });
});

test('declining is forbidden, whatever the request\'s status', function (string $case, string $state): void {
    [$organization, $approver, $requester] = approvalFixture();
    $owner                                 = $case === 'own request' ? $approver : $requester;
    $request                               = $organization->run(fn() => PtoRequest::factory()->{$state}()->create(['user_id' => $owner->id]));

    actingAs($case === 'no permission' ? $requester : $approver)->post(declineTimeOffUrl($organization, $request))->assertForbidden();

    expect($organization->run(fn() => $request->fresh()->status))->toBe($request->status);
})->with([
    'no permission, pending' => ['no permission', 'pending'],
    'no permission, decided' => ['no permission', 'approved'],
    'own request, pending'   => ['own request', 'pending'],
    'own request, decided'   => ['own request', 'declined'],
]);

test('declining a request decided or withdrawn in the meantime says so instead of refusing access', function (string $state, string $message): void {
    [$organization, $approver, $requester] = approvalFixture();
    $request                               = $organization->run(fn() => PtoRequest::factory()->{$state}()->create(['user_id' => $requester->id]));

    actingAs($approver)->post(declineTimeOffUrl($organization, $request))
        ->assertRedirect()
        ->assertSessionHasErrors(['request' => $message]);

    expect($organization->run(fn() => $request->fresh()->status))->toBe($request->status);
})->with([
    'approved'  => ['approved', 'This request has already been decided.'],
    'declined'  => ['declined', 'This request has already been decided.'],
    'cancelled' => ['cancelled', 'This request was withdrawn.'],
]);

test('a rejection reason is kept on every day of the period and the requester is told it', function (): void {
    [$organization, $approver, $requester] = approvalFixture();
    $days                                  = $organization->run(function () use ($requester): array {
        $batch = (string) Illuminate\Support\Str::uuid();

        return array_map(
            fn(string $date): PtoRequest => PtoRequest::factory()->create(['user_id' => $requester->id, 'batch_id' => $batch, 'date' => $date]),
            ['2026-12-21', '2026-12-22'],
        );
    });

    Illuminate\Support\Facades\Notification::fake();

    actingAs($approver)->post(declineTimeOffUrl($organization, $days[0]), ['reason' => '  Sprint review that morning  '])
        ->assertRedirect()
        ->assertInertiaFlash('toast.message', 'Request rejected')
        ->assertInertiaFlash('toast.description', "{$requester->name} sees your reason.");

    expect($organization->run(fn() => PtoRequest::query()->whereKey(array_map(fn(PtoRequest $day): int => $day->id, $days))->pluck('decision_reason')->all()))
        ->toBe(['Sprint review that morning', 'Sprint review that morning']);

    Illuminate\Support\Facades\Notification::assertSentTo(
        $requester,
        App\Notifications\PtoRequestDeclined::class,
        fn(App\Notifications\PtoRequestDeclined $notification): bool => $notification->reason === 'Sprint review that morning',
    );
});

test('the reason is optional, and a blank one is stored as none', function (string $reason): void {
    [$organization, $approver, $requester] = approvalFixture();
    $request                               = $organization->run(fn() => PtoRequest::factory()->create(['user_id' => $requester->id]));

    actingAs($approver)->post(declineTimeOffUrl($organization, $request), ['reason' => $reason])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.description', "{$requester->name} is notified.");

    $organization->run(function () use ($request): void {
        $request->refresh();

        expect($request->status)->toBe(PtoRequestStatus::Declined)
            ->and($request->decision_reason)->toBeNull();
    });
})->with(['empty' => [''], 'spaces' => ['   ']]);

test('a reason over 500 characters is refused and the request stays pending', function (): void {
    [$organization, $approver, $requester] = approvalFixture();
    $request                               = $organization->run(fn() => PtoRequest::factory()->create(['user_id' => $requester->id]));

    actingAs($approver)->post(declineTimeOffUrl($organization, $request), ['reason' => str_repeat('a', 501)])
        ->assertSessionHasErrors('reason');

    expect($organization->run(fn() => $request->fresh()->status))->toBe(PtoRequestStatus::Pending);
});
