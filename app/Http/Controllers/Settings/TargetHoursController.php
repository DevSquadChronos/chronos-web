<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Actions\TargetHours\FillTargetMonth;
use App\Actions\TargetHours\RestoreTargetMonth;
use App\Actions\TargetHours\StoreTargetMonth;
use App\Enums\TargetHourMode;
use App\Http\Requests\Settings\DefaultTargetUpdateRequest;
use App\Http\Requests\Settings\StoreMonthlyHourTargetRequest;
use App\Http\Requests\Settings\UpdateMonthlyHourTargetRequest;
use App\Models\MonthlyHourTarget;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use App\Support\TargetHours\WorkdaysInMonth;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class TargetHoursController
{
    use AuthorizesRequests;

    public function edit(Request $request): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user = $request->user();

        $membership = OrganizationUser::query()
            ->select(['id', 'default_target_minutes', 'expected_weekly_hours'])
            ->forMember($organization, $user)
            ->active()
            ->firstOrFail();

        $currentMonth = CarbonImmutable::now($user->resolvedTimezone())->startOfMonth();

        return Inertia::render('organization-settings/target-hours', [
            'defaultTargetMinutes' => $membership->dailyTargetMinutes($organization),
            'hasPersonalDefault'   => $membership->default_target_minutes !== null,
            'workHoursMinutes'     => $membership->workHoursDailyTarget($organization),
            'weeklyHours'          => $membership->weeklyHours($organization),
            'accountTimezone'      => $user->resolvedTimezone(),
            'currentMonth'         => $currentMonth->format('Y-m'),
            'availableMonths'      => $this->monthOptions($currentMonth),
            'targets'              => Inertia::defer(fn(): array => $this->targetRows($user, $currentMonth)),
        ]);
    }

    public function updateDefault(DefaultTargetUpdateRequest $request): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $minutes = (int) $request->validated('default_target_minutes');

        OrganizationUser::query()
            ->forMember($organization, $request->user())
            ->active()
            ->firstOrFail()
            ->update(['default_target_minutes' => $minutes]);

        return back();
    }

    public function destroyDefault(Request $request): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        OrganizationUser::query()
            ->forMember($organization, $request->user())
            ->active()
            ->firstOrFail()
            ->update(['default_target_minutes' => null]);

        return back();
    }

    /**
     * @throws Throwable
     */
    public function storeMonth(StoreMonthlyHourTargetRequest $request, StoreTargetMonth $storeTargetMonth): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $storeTargetMonth->handle($user, $request->validated());

        return back();
    }

    public function updateMonth(UpdateMonthlyHourTargetRequest $request, string $month, FillTargetMonth $fillTargetMonth): RedirectResponse
    {
        /** @var User $user */
        $user   = $request->user();
        $target = $this->ownedMonth($user, $month);

        $this->authorize('update', $target);
        $this->assertEligibleMonth($user, $month);

        $fillTargetMonth->handle($target, $request->validated());
        $target->save();

        return back();
    }

    public function destroyMonth(Request $request, string $month): RedirectResponse
    {
        /** @var User $user */
        $user   = $request->user();
        $target = $this->ownedMonth($user, $month);

        $this->authorize('delete', $target);
        $this->assertEligibleMonth($user, $month);

        $target->delete();

        return back();
    }

    /**
     * @throws Throwable
     */
    public function restoreMonth(Request $request, string $month, RestoreTargetMonth $restoreTargetMonth): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $restoreTargetMonth->handle($user, $month);

        return back();
    }

    private function ownedMonth(User $user, string $month): MonthlyHourTarget
    {
        return MonthlyHourTarget::query()
            ->forUserMonth($user, "$month-01")
            ->firstOrFail();
    }

    private function assertEligibleMonth(User $user, string $month): void
    {
        $current = CarbonImmutable::now($user->resolvedTimezone())->startOfMonth();
        $allowed = array_column($this->monthOptions($current), 'month');

        if (!in_array($month, $allowed, true)) {
            throw ValidationException::withMessages(['month' => __('Choose a month from the current month or the next 11.')]);
        }
    }

    /** @return array<int, array{month: string, label: string, workdays: int}> */
    private function monthOptions(CarbonImmutable $current): array
    {
        $options = [];

        for ($index = 0; $index < 12; $index++) {
            $month     = $current->addMonths($index);
            $options[] = [
                'month'    => $month->format('Y-m'),
                'label'    => $month->translatedFormat('F Y'),
                'workdays' => WorkdaysInMonth::count($month),
            ];
        }

        return $options;
    }

    /** @return array<int, array<string, int|string|null>> */
    private function targetRows(User $user, CarbonImmutable $current): array
    {
        return MonthlyHourTarget::query()
            ->where('user_id', $user->id)
            ->whereDate('month', '>=', $current->toDateString())
            ->oldest('month')
            ->get()
            ->map(function (MonthlyHourTarget $target): array {
                $workdays = WorkdaysInMonth::count($target->month);
                $isDaily  = $target->mode === TargetHourMode::PerWorkday;

                return [
                    'month'               => $target->month->format('Y-m'),
                    'mode'                => $target->mode->value,
                    'targetMinutes'       => $target->target_minutes,
                    'note'                => $target->note,
                    'workdays'            => $workdays,
                    'monthTotalMinutes'   => $isDaily ? $target->target_minutes * $workdays : $target->target_minutes,
                    'dailyDisplayMinutes' => (int) round($target->target_minutes / $target->workdayDivisor()),
                ];
            })
            ->all();
    }
}
