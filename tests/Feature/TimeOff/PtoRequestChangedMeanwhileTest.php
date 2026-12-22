<?php

declare(strict_types = 1);

use App\Actions\TimeOff\ApprovePtoRequest;
use App\Actions\TimeOff\CancelPtoRequest;
use App\Actions\TimeOff\DeclinePtoRequest;
use App\Enums\PtoRequestStatus;
use App\Models\PtoRequest;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/** The policy checks the request before these actions run; they look again once the rows are locked. */
dataset('time off decisions', [
    'approve' => [fn(PtoRequest $request, User $approver) => app(ApprovePtoRequest::class)->handle($request, $approver)],
    'decline' => [fn(PtoRequest $request, User $approver) => app(DeclinePtoRequest::class)->handle($request, $approver, null)],
    'cancel'  => [fn(PtoRequest $request) => app(CancelPtoRequest::class)->handle($request)],
]);

test('a request decided by someone else meanwhile keeps that decision', function (Closure $decide): void {
    [$organization, $approver, $requester] = approvalFixture();

    $organization->run(function () use ($decide, $approver, $requester): void {
        $request = PtoRequest::factory()->create(['user_id' => $requester->id]);
        PtoRequest::query()->whereKey($request->id)->update(['status' => PtoRequestStatus::Declined]);

        expect(fn() => $decide($request, $approver))->toThrow(ValidationException::class)
            ->and($request->fresh()->status)->toBe(PtoRequestStatus::Declined)
            ->and(TimeEntry::query()->count())->toBe(0);
    });
})->with('time off decisions');

test('a request deleted meanwhile is not found', function (Closure $decide): void {
    [$organization, $approver, $requester] = approvalFixture();

    $organization->run(function () use ($decide, $approver, $requester): void {
        $request = PtoRequest::factory()->create(['user_id' => $requester->id]);
        PtoRequest::query()->whereKey($request->id)->delete();

        expect(fn() => $decide($request, $approver))->toThrow(ModelNotFoundException::class)
            ->and(TimeEntry::query()->count())->toBe(0);
    });
})->with('time off decisions');

test('a request made before periods existed is a period of its own', function (): void {
    [$organization, $approver, $requester] = approvalFixture();

    $organization->run(function () use ($approver, $requester): void {
        [$request, $other] = [
            PtoRequest::factory()->create(['user_id' => $requester->id, 'batch_id' => null, 'date' => '2026-12-07']),
            PtoRequest::factory()->create(['user_id' => $requester->id, 'batch_id' => null, 'date' => '2026-12-08']),
        ];

        app(ApprovePtoRequest::class)->handle($request, $approver);

        expect($request->fresh()->status)->toBe(PtoRequestStatus::Approved)
            ->and($other->fresh()->status)->toBe(PtoRequestStatus::Pending)
            ->and($request->periodDays()->modelKeys())->toBe([$request->id]);
    });
});
