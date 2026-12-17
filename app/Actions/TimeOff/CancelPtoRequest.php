<?php

declare(strict_types = 1);

namespace App\Actions\TimeOff;

use App\Enums\PtoRequestStatus;
use App\Events\PtoRequestCancelled;
use App\Models\PtoRequest;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Withdraws a Pending request, every day of its period at once. The rows are re-read under
 * a lock, so a request decided in the meantime is left untouched.
 */
class CancelPtoRequest
{
    /** @throws ValidationException */
    public function handle(PtoRequest $ptoRequest): PtoRequest
    {
        return DB::transaction(function () use ($ptoRequest): PtoRequest {
            $days = PtoRequest::query()->lockForUpdate()->periodOf($ptoRequest)->get();

            if ($days->isEmpty()) {
                throw new ModelNotFoundException()->setModel(PtoRequest::class, [$ptoRequest->id]);
            }

            $notPending = $days->first(fn(PtoRequest $day): bool => !$day->isPending());

            if ($notPending !== null) {
                throw ValidationException::withMessages(['request' => $notPending->notPendingMessage()]);
            }

            $days->each(function (PtoRequest $day): void {
                $day->update(['status' => PtoRequestStatus::Cancelled]);

                PtoRequestCancelled::dispatch($day);
            });

            $first = $days->first();

            Log::info('PTO request cancelled', [
                'organization_id' => $first->organization_id,
                'user_id'         => $first->user_id,
                'pto_request_ids' => $days->pluck('id')->all(),
            ]);

            return $first;
        });
    }
}
