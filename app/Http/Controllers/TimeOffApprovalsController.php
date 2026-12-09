<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\TimeOff\ApprovePtoRequest;
use App\Actions\TimeOff\CountPtoRequestsToApprove;
use App\Actions\TimeOff\DeclinePtoRequest;
use App\Enums\PtoRequestStatus;
use App\Http\Requests\TimeOff\ApprovePtoRequestRequest;
use App\Http\Requests\TimeOff\DeclinePtoRequestRequest;
use App\Http\Resources\PtoApprovalResource;
use App\Models\Organization;
use App\Models\PtoRequest;
use App\Models\User;
use App\Support\PtoPeriodLabel;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TimeOffApprovalsController
{
    use AuthorizesRequests;

    private const int LIST_LIMIT = 50;

    public function index(Request $request, CountPtoRequestsToApprove $countPtoRequestsToApprove): Response
    {
        /** @var Organization $organization */
        $organization = tenant();
        /** @var User $approver */
        $approver = $request->user();

        $this->authorize('viewApprovals', [PtoRequest::class, $organization]);

        return Inertia::render('time-off/approvals', [
            'timezone'       => $organization->resolvedTimezone(),
            'approvalsCount' => $countPtoRequestsToApprove->handle($approver),
            'toApprove'      => Inertia::defer(fn(): array => PtoApprovalResource::collection(PtoRequest::onePerPeriod(
                PtoRequest::query()
                    ->with(['user:id,name,avatar,avatar_path', 'period'])
                    ->where('status', PtoRequestStatus::Pending)
                    ->where('user_id', '!=', $approver->id)
                    ->orderBy('date')
                    ->orderBy('id')
                    ->get(),
            ))->resolve()),
            'approved' => Inertia::defer(fn(): array => PtoApprovalResource::collection(PtoRequest::onePerPeriod(
                PtoRequest::query()
                    ->with(['user:id,name,avatar,avatar_path', 'decider:id,name', 'period'])
                    ->where('status', PtoRequestStatus::Approved)
                    ->orderByDesc('date')
                    ->orderByDesc('id')
                    ->limit(self::LIST_LIMIT * PtoRequest::MAX_PERIOD_DAYS)
                    ->get(),
            )->take(self::LIST_LIMIT)->values())->resolve()),
        ]);
    }

    public function approve(ApprovePtoRequestRequest $request, PtoRequest $ptoRequest, ApprovePtoRequest $approvePtoRequest): RedirectResponse
    {
        /** @var User $approver */
        $approver = $request->user();

        $first = $approvePtoRequest->handle($ptoRequest, $approver);

        Inertia::flash('toast', [
            'type'        => 'success',
            'message'     => __('Time off approved'),
            'description' => $first->user->name . ' · ' . $this->periodLabel($first),
        ]);

        return back();
    }

    public function decline(DeclinePtoRequestRequest $request, PtoRequest $ptoRequest, DeclinePtoRequest $declinePtoRequest): RedirectResponse
    {
        /** @var User $approver */
        $approver = $request->user();
        $reason   = $request->reason();

        $first = $declinePtoRequest->handle($ptoRequest, $approver, $reason);

        Inertia::flash('toast', [
            'type'        => 'success',
            'message'     => __('Request rejected'),
            'description' => is_null($reason)
                ? __(':name is notified.', ['name' => $first->user->name])
                : __(':name sees your reason.', ['name' => $first->user->name]),
        ]);

        return back();
    }

    private function periodLabel(PtoRequest $ptoRequest): string
    {
        $days = PtoRequest::query()->periodOf($ptoRequest)->get();

        return PtoPeriodLabel::format($days->first()->date, $days->last()->date);
    }
}
