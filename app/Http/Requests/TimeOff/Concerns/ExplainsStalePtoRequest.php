<?php

declare(strict_types = 1);

namespace App\Http\Requests\TimeOff\Concerns;

use Illuminate\Validation\ValidationException;

/**
 * A request decided or withdrawn while the page was open is explained with the same message
 * the actions give, so the page shows it as a toast instead of an access-denied page.
 */
trait ExplainsStalePtoRequest
{
    abstract protected function anyStatusAbility(): string;

    protected function failedAuthorization(): void
    {
        if ($this->user()?->can($this->anyStatusAbility(), $this->route('ptoRequest')) ?? false) {
            throw ValidationException::withMessages(['request' => __('This request has already been decided.')]);
        }

        parent::failedAuthorization();
    }
}
