<?php

declare(strict_types = 1);

namespace App\Actions\TargetHours;

use App\Models\MonthlyHourTarget;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Undoes the deletion of the user's target for a month, only within a few seconds of it.
 */
class RestoreTargetMonth
{
    public const int WINDOW_SECONDS = 10;

    /**
     * @param string $month the month as Y-m
     *
     * @throws AuthorizationException
     * @throws ValidationException|Throwable
     */
    public function handle(User $user, string $month): void
    {
        DB::transaction(function () use ($user, $month): void {
            $target = MonthlyHourTarget::query()
                ->withTrashed()
                ->forUserMonth($user, "$month-01")
                ->lockForUpdate()
                ->firstOrFail();

            Gate::forUser($user)->authorize('restore', $target);

            throw_if(
                !$target->trashed() || $target->deleted_at->lt(now()->subSeconds(self::WINDOW_SECONDS)),
                ValidationException::withMessages(['month' => __('This Undo is no longer available.')])
            );

            $target->restore();
        });
    }
}
