<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\TimeOff\CancelPtoRequest;
use App\Actions\TimeOff\CountPtoRequestsToApprove;
use App\Actions\TimeOff\RequestPto;
use App\Actions\TimeOff\ResolveExpectedDaySeconds;
use App\Actions\TimeOff\ResolvePtoApprovers;
use App\Actions\TimeOff\ResolvePtoBalance;
use App\Enums\PtoRequestStatus;
use App\Http\Requests\TimeOff\CancelPtoRequestRequest;
use App\Http\Requests\TimeOff\StorePtoRequestRequest;
use App\Http\Resources\PtoRequestResource;
use App\Models\Organization;
use App\Models\PtoRequest;
use App\Models\User;
use App\Support\PtoPeriodLabel;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TimeOffController
{
    use AuthorizesRequests;

    public function index(
        Request $request,
        ResolveExpectedDaySeconds $resolveExpectedDaySeconds,
        ResolvePtoBalance $resolvePtoBalance,
        CountPtoRequestsToApprove $countPtoRequestsToApprove,
    ): Response {
        /** @var Organization $organization */
        $organization = tenant();
        /** @var User $member */
        $member = $request->user();

        $this->authorize('viewAny', [PtoRequest::class, $organization]);

        $allowanceSeconds = $organization->timeOffAllowanceSeconds();
        $today            = CarbonImmutable::now($organization->resolvedTimezone());
        $thisYear         = $today->year;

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
            'bookedDays'         => PtoRequest::query()
                ->where('user_id', $member->id)
                ->where('date', '>=', $today->toDateString())
                ->live()
                ->orderBy('date')
                ->get(['date', 'status'])
                ->map(fn(PtoRequest $day): array => ['date' => $day->date->toDateString(), 'status' => $day->status->value])
                ->all(),
            'approvalsCount' => $member->can('viewApprovals', [PtoRequest::class, $organization])
                ? $countPtoRequestsToApprove->handle($member)
                : null,
            'requests' => Inertia::defer(fn(): array => PtoRequestResource::collection(PtoRequest::onePerPeriod(
                PtoRequest::query()
                    ->with('period')
                    ->where('user_id', $member->id)
                    ->where('status', '!=', PtoRequestStatus::Cancelled)
                    ->orderByDesc('date')
                    ->orderByDesc('id')
                    ->get(),
            ))->resolve()),
        ]);
    }

    public function store(StorePtoRequestRequest $request, RequestPto $requestPto, ResolvePtoApprovers $resolvePtoApprovers): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();
        /** @var User $member */
        $member = $request->user();

        $created = $requestPto->handle($organization, $member, $request->dates(), $request->hours());

        $approvers = $resolvePtoApprovers->handle($organization, $member->id);
        $days      = $created->sortBy(fn(PtoRequest $day): string => $day->date->toDateString());
        $period    = PtoPeriodLabel::format($days->first()->date, $days->last()->date);

        Inertia::flash('toast', [
            'type'        => 'success',
            'message'     => __('Request sent'),
            'description' => match ($approvers->count()) {
                0       => $period,
                1       => __(':period · :name reviews it next.', ['period' => $period, 'name' => $approvers->first()->name]),
                default => __(':period · Your approvers review it next.', ['period' => $period]),
            },
        ]);

        return back();
    }

    public function cancel(CancelPtoRequestRequest $request, PtoRequest $ptoRequest, CancelPtoRequest $cancelPtoRequest): RedirectResponse
    {
        $cancelPtoRequest->handle($ptoRequest);

        $days = PtoRequest::query()->periodOf($ptoRequest)->get();

        Inertia::flash('toast', [
            'type'        => 'success',
            'message'     => __('Request withdrawn'),
            'description' => PtoPeriodLabel::format($days->first()->date, $days->last()->date),
        ]);

        return back();
    }
}
