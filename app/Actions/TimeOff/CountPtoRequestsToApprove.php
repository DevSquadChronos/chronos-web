<?php

declare(strict_types = 1);

namespace App\Actions\TimeOff;

use App\Enums\PtoRequestStatus;
use App\Models\PtoRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** How many Pending requests (periods, not days) are waiting on the given approver: every one but their own. */
class CountPtoRequestsToApprove
{
    public function handle(User $approver): int
    {
        return (int) DB::query()
            ->fromSub(
                PtoRequest::query()
                    ->select('id', 'batch_id')
                    ->where('status', PtoRequestStatus::Pending)
                    ->where('user_id', '!=', $approver->id),
                'pending',
            )
            ->selectRaw('COUNT(DISTINCT COALESCE(batch_id, CONCAT(\'single-\', id))) as total')
            ->value('total');
    }
}
