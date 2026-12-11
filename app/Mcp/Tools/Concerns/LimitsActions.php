<?php

declare(strict_types = 1);

namespace App\Mcp\Tools\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Tools that change the member's time share a tighter limit than reading.
 */
trait LimitsActions
{
    private const int ACTIONS_PER_MINUTE = 20;

    protected function tooManyActions(User $user): bool
    {
        return RateLimiter::attempt("mcp-actions:{$user->id}", self::ACTIONS_PER_MINUTE, fn(): bool => true) === false;
    }

    protected function tooManyActionsMessage(): string
    {
        return 'Too many changes in a short time. Wait a minute and try again.';
    }
}
