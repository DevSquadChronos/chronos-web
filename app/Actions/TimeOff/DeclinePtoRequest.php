<?php

declare(strict_types = 1);

namespace App\Actions\TimeOff;

use App\Enums\PtoRequestStatus;
use App\Models\PtoRequest;
use App\Models\User;
use App\Notifications\PtoRequestDeclined;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Declines a Pending request, every day of its period at once, with an optional reason only
 * the requester sees. The rows are re-read under a lock, so a request decided or cancelled
 * in the meantime is left untouched.
 */
class DeclinePtoRequest
{
    /** @throws ValidationException */
    public function handle(PtoRequest $ptoRequest, User $approver, ?string $reason = null): PtoRequest
    {
        return DB::transaction(function () use ($ptoRequest, $approver, $reason): PtoRequest {
            $days = PtoRequest::query()->with('user')->lockForUpdate()->periodOf($ptoRequest)->get();

            if ($days->isEmpty()) {
                throw new ModelNotFoundException()->setModel(PtoRequest::class, [$ptoRequest->id]);
            }

            $notPending = $days->first(fn(PtoRequest $day): bool => !$day->isPending());

            if ($notPending !== null) {
                throw ValidationException::withMessages(['request' => $notPending->notPendingMessage()]);
            }

            $decidedAt = now();

            $days->each(fn(PtoRequest $day): bool => $day->update([
                'status'          => PtoRequestStatus::Declined,
                'decided_by'      => $approver->id,
                'decided_at'      => $decidedAt,
                'decision_reason' => $reason,
            ]));

            $first = $days->first();

            $first->user->notify(new PtoRequestDeclined($first->date, $days->last()->date, $reason));

            Log::info('PTO request declined', [
                'organization_id' => $first->organization_id,
                'user_id'         => $first->user_id,
                'decided_by'      => $approver->id,
                'pto_request_ids' => $days->pluck('id')->all(),
            ]);

            return $first;
        });
    }
}
