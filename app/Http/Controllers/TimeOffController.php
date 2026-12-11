<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\TimeOff\CancelPtoRequest;
use App\Actions\TimeOff\RequestPto;
use App\Actions\TimeOff\ResolveExpectedDaySeconds;
use App\Actions\TimeOff\ResolvePtoBalance;
use App\Enums\PtoRequestStatus;
use App\Http\Requests\TimeOff\CancelPtoRequestRequest;
use App\Http\Requests\TimeOff\StorePtoRequestRequest;
use App\Http\Resources\PtoRequestResource;
use App\Models\Organization;
use App\Models\PtoRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TimeOffController
{
    use AuthorizesRequests;

    public function index(Request $request, ResolveExpectedDaySeconds $resolveExpectedDaySeconds, ResolvePtoBalance $resolvePtoBalance): Response
    {
        /** @var Organization $organization */
        $organization = tenant();
        /** @var User $member */
        $member = $request->user();

        $this->authorize('viewAny', [PtoRequest::class, $organization]);

        $requests = PtoRequest::query()
            ->with('period')
            ->where('user_id', $member->id)
            ->where('status', '!=', PtoRequestStatus::Cancelled)
            ->orderByDesc('date')
            ->get();

        $allowanceSeconds = $organization->timeOffAllowanceSeconds();
        $thisYear         = CarbonImmutable::now($organization->resolvedTimezone())->year;

        return Inertia::render('time-off/index', [
            'timezone' => $organization->resolvedTimezone(),
            'balances' => $allowanceSeconds === null ? null : [
                'allowanceSeconds' => $allowanceSeconds,
                'available'        => [
                    $thisYear     => $resolvePtoBalance->handle($organization, $member, $thisYear),
                    $thisYear + 1 => $resolvePtoBalance->handle($organization, $member, $thisYear + 1),
                ],
            ],
            'expectedDaySeconds' => $resolveExpectedDaySeconds->handle($organization, $member, CarbonImmutable::now()->startOfWeek()),
            'requests'           => PtoRequestResource::collection(PtoRequest::onePerPeriod($requests))->resolve(),
        ]);
    }

    public function store(StorePtoRequestRequest $request, RequestPto $requestPto): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();
        /** @var User $member */
        $member = $request->user();

        $created = $requestPto->handle($organization, $member, $request->dates(), $request->hours());

        Inertia::flash('toast', [
            'type'    => 'success',
            'message' => trans_choice('{1} Time off requested for 1 day.|[2,*] Time off requested for :count days.', $created->count()),
        ]);

        return back();
    }

    public function cancel(CancelPtoRequestRequest $request, PtoRequest $ptoRequest, CancelPtoRequest $cancelPtoRequest): RedirectResponse
    {
        $cancelPtoRequest->handle($ptoRequest);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Time off request cancelled.')]);

        return back();
    }
}
