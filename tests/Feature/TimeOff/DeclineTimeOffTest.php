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

test('declining is forbidden', function (string $case): void {
    [$organization, $approver, $requester] = approvalFixture();
    $request                               = $organization->run(fn() => PtoRequest::factory()->{in_array($case, ['approved', 'declined'], true) ? $case : 'pending'}()->create(['user_id' => $requester->id]));

    if ($case === 'own request') {
        $request->update(['user_id' => $approver->id]);
    }

    $before = $organization->run(fn() => $request->fresh()->status);
    actingAs($case === 'no permission' ? $requester : $approver)->post(declineTimeOffUrl($organization, $request))->assertForbidden();

    expect($organization->run(fn() => $request->fresh()->status))->toBe($before);
})->with(['no permission', 'own request', 'approved', 'declined']);
