<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\TimeOff\ApprovePtoRequest;
use App\Actions\TimeOff\DeclinePtoRequest;
use App\Actions\TimeOff\ListUpcomingTimeOff;
use App\Enums\PtoRequestStatus;
use App\Http\Requests\TimeOff\ApprovePtoRequestRequest;
use App\Http\Requests\TimeOff\DeclinePtoRequestRequest;
use App\Http\Resources\PtoApprovalResource;
use App\Http\Resources\UpcomingTimeOffResource;
use App\Models\Organization;
use App\Models\PtoRequest;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TimeOffApprovalsController
{
    use AuthorizesRequests;

    private const int LIST_LIMIT = 50;

    public function index(Request $request, ListUpcomingTimeOff $listUpcomingTimeOff): Response
    {
        /** @var Organization $organization */
        $organization = tenant();
        /** @var User $approver */
        $approver = $request->user();

        $this->authorize('viewApprovals', [PtoRequest::class, $organization]);

        $timezone = $approver->resolvedTimezone();

        $pending = PtoRequest::query()
            ->with(['user:id,name', 'period'])
            ->where('status', PtoRequestStatus::Pending)
            ->orderBy('date')
            ->get();

        $declined = PtoRequest::query()
            ->with(['user:id,name', 'period'])
            ->where('status', PtoRequestStatus::Declined)
            ->orderByDesc('decided_at')
            ->limit(self::LIST_LIMIT)
            ->get();

        return Inertia::render('time-off/approvals', [
            'timezone' => $timezone,
            'pending'  => PtoApprovalResource::collection(PtoRequest::onePerPeriod($pending))->resolve(),
            'upcoming' => UpcomingTimeOffResource::collection($listUpcomingTimeOff->handle())->resolve(),
            'declined' => PtoApprovalResource::collection(PtoRequest::onePerPeriod($declined))->resolve(),
        ]);
    }

    public function approve(ApprovePtoRequestRequest $request, PtoRequest $ptoRequest, ApprovePtoRequest $approvePtoRequest): RedirectResponse
    {
        /** @var User $approver */
        $approver = $request->user();

        $approvePtoRequest->handle($ptoRequest, $approver);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Time off approved.')]);

        return back();
    }

    public function decline(DeclinePtoRequestRequest $request, PtoRequest $ptoRequest, DeclinePtoRequest $declinePtoRequest): RedirectResponse
    {
        /** @var User $approver */
        $approver = $request->user();

        $declinePtoRequest->handle($ptoRequest, $approver);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Time off declined.')]);

        return back();
    }
}
