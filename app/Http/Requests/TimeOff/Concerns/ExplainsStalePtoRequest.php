<?php

declare(strict_types = 1);

namespace App\Http\Requests\TimeOff\Concerns;

use App\Models\PtoRequest;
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
        $ptoRequest = $this->route('ptoRequest');

        if ($ptoRequest instanceof PtoRequest && ($this->user()?->can($this->anyStatusAbility(), $ptoRequest) ?? false)) {
            throw ValidationException::withMessages(['request' => $ptoRequest->notPendingMessage()]);
        }

        parent::failedAuthorization();
    }
}
