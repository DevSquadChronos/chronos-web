<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Enums\TargetHourMode;
use App\Http\Requests\Settings\DefaultTargetUpdateRequest;
use App\Http\Requests\Settings\StoreMonthlyHourTargetRequest;
use App\Http\Requests\Settings\UpdateMonthlyHourTargetRequest;
use App\Models\MonthlyHourTarget;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use App\Support\TargetHours\DefaultDailyTarget;
use App\Support\TargetHours\WorkdaysInMonth;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TargetHoursController
{
    use AuthorizesRequests;

    private const RESTORE_WINDOW_SECONDS = 10;

    public function edit(Request $request): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        $membership = OrganizationUser::query()
            ->select(['id', 'default_target_minutes', 'expected_weekly_hours'])
            ->forMember($organization, $request->user())
            ->active()
            ->firstOrFail();

        $weeklyHours      = (float) ($membership->expected_weekly_hours ?? $organization->expectedWeeklyHours());
        $workHoursMinutes = DefaultDailyTarget::fromWeeklyHours($weeklyHours);

        /** @var User $user */
        $user         = $request->user();
        $currentMonth = CarbonImmutable::now($user->resolvedTimezone())->startOfMonth();

        return Inertia::render('organization-settings/target-hours', [
            'defaultTargetMinutes' => $membership->default_target_minutes ?? $workHoursMinutes,
            'hasPersonalDefault'   => $membership->default_target_minutes !== null,
            'workHoursMinutes'     => $workHoursMinutes,
            'weeklyHours'          => $weeklyHours,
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

    public function storeMonth(StoreMonthlyHourTargetRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user  = $request->user();
        $data  = $request->validated();
        $month = $data['month'] . '-01';

        try {
            DB::transaction(function () use ($user, $data, $month): void {
                $target = MonthlyHourTarget::query()
                    ->withTrashed()
                    ->where('user_id', $user->id)
                    ->whereDate('month', $month)
                    ->lockForUpdate()
                    ->first();

                if ($target !== null && !$target->trashed()) {
                    throw ValidationException::withMessages(['month' => 'This month already has a target.']);
                }

                $target ??= new MonthlyHourTarget();
                $target->user_id = $user->id;
                $target->month   = CarbonImmutable::parse($month);
                $this->applyMonthData($target, $data);

                if ($target->trashed()) {
                    $target->restore();
                }

                $target->save();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['month' => 'This month already has a target.']);
        }

        return back();
    }

    public function updateMonth(UpdateMonthlyHourTargetRequest $request, string $month): RedirectResponse
    {
        /** @var User $user */
        $user   = $request->user();
        $target = $this->ownedMonth($user, $month);
        $this->authorize('update', $target);
        $this->assertEligibleMonth($user, $month);

        $this->applyMonthData($target, $request->validated());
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

    public function restoreMonth(Request $request, string $month): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        DB::transaction(function () use ($user, $month): void {
            $target = MonthlyHourTarget::query()
                ->withTrashed()
                ->where('user_id', $user->id)
                ->whereDate('month', "{$month}-01")
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorize('restore', $target);

            if (!$target->trashed() || $target->deleted_at->lt(now()->subSeconds(self::RESTORE_WINDOW_SECONDS))) {
                throw ValidationException::withMessages(['month' => 'This Undo is no longer available.']);
            }

            $target->restore();
        });

        return back();
    }

    private function ownedMonth(User $user, string $month): MonthlyHourTarget
    {
        return MonthlyHourTarget::query()
            ->where('user_id', $user->id)
            ->whereDate('month', "{$month}-01")
            ->firstOrFail();
    }

    private function assertEligibleMonth(User $user, string $month): void
    {
        $current = CarbonImmutable::now($user->resolvedTimezone())->startOfMonth();
        $allowed = array_column($this->monthOptions($current), 'month');

        if (!in_array($month, $allowed, true)) {
            throw ValidationException::withMessages(['month' => 'Choose a month from the current month or the next 11.']);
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
                'label'    => $month->format('F Y'),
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
            ->orderBy('month')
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
                    'dailyDisplayMinutes' => $isDaily ? $target->target_minutes : (int) round($target->target_minutes / $workdays),
                ];
            })
            ->all();
    }

    /** @param array<string, mixed> $data */
    private function applyMonthData(MonthlyHourTarget $target, array $data): void
    {
        $target->mode           = TargetHourMode::from($data['mode']);
        $target->target_minutes = $target->mode === TargetHourMode::PerWorkday
            ? (int) $data['per_workday_minutes']
            : (int) $data['month_total_hours'] * CarbonImmutable::MINUTES_PER_HOUR;
        $target->note = $data['note'] ?? null;
    }
}
