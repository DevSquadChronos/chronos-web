<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Enums\Can;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ImpersonationController
{
    use AuthorizesRequests;

    public function store(User $user): RedirectResponse
    {
        $this->authorize(Can::Impersonate->value);

        abort_if(session()->has('impersonate'), 403, __('Stop impersonating before impersonating someone else.'));

        abort_unless($user->hasVerifiedEmail(), 403, __('Cannot impersonate a user with an unverified email.'));

        session([
            'impersonate'  => $user->id,
            'impersonator' => auth()->id(),
        ]);

        Inertia::flash('toast', [
            'type'    => 'success',
            'message' => __('Now impersonating :name.', ['name' => $user->name]),
        ]);

        return to_route('home');
    }

    public function destroy(): RedirectResponse
    {
        $impersonatorId = session('impersonator');

        session()->forget(['impersonate', 'impersonator']);

        if ($impersonatorId) {
            auth()->loginUsingId($impersonatorId);
        }

        return to_route('home');
    }
}
