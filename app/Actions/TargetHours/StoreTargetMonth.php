<?php

declare(strict_types = 1);

namespace App\Actions\TargetHours;

use App\Models\MonthlyHourTarget;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Creates the user's target for a month, reviving a soft-deleted one for that month in place,
 * and refuses when the month already has a live target.
 */
class StoreTargetMonth
{
    public function __construct(private readonly FillTargetMonth $fillTargetMonth) {}

    /**
     * @param array<string, mixed> $data the validated form, with month as Y-m
     *
     * @throws ValidationException|Throwable
     */
    public function handle(User $user, array $data): void
    {
        $month = $data['month'] . '-01';

        try {
            DB::transaction(function () use ($user, $data, $month): void {
                $target = MonthlyHourTarget::query()
                    ->withTrashed()
                    ->forUserMonth($user, $month)
                    ->lockForUpdate()
                    ->first();

                if (!is_null($target) && !$target->trashed()) {
                    throw ValidationException::withMessages(['month' => __('This month already has a target.')]);
                }

                $target ??= new MonthlyHourTarget();
                $target->user_id = $user->id;
                $target->month   = CarbonImmutable::parse($month);
                $this->fillTargetMonth->handle($target, $data);

                if ($target->trashed()) {
                    $target->restore();
                }

                $target->save();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['month' => __('This month already has a target.')]);
        }
    }
}
