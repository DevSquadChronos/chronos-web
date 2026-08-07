<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Admin;

use App\Enums\Can;
use App\Http\Requests\Admin\ListUsersRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UsersController
{
    use AuthorizesRequests;

    public function index(ListUsersRequest $request): Response
    {
        $this->authorize(Can::AccessAdmin->value);

        $users = User::query()
            ->with('permissions')
            ->search($request->string('search'))
            ->orderBy($request->sort_by, $request->sort_dir)
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('admin/users/index', [
            'users'       => $users,
            'permissions' => Permission::orderBy('name')->get(),
            'filters'     => $request->only('search', 'sort_by', 'sort_dir'),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $this->authorize(Can::AccessAdmin->value);

        $user->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('User updated.')]);

        return back();
    }

    public function updatePermissions(Request $request, User $user): RedirectResponse
    {
        $this->authorize(Can::AccessAdmin->value);

        $request->validate([
            'permissions'   => ['array'],
            'permissions.*' => ['integer', 'exists:permissions,id'],
        ]);

        $user->syncPermissions($request->permissions ?? []);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Permissions updated.')]);

        return back();
    }

    public function impersonate(User $user): RedirectResponse
    {
        $this->authorize(Can::Impersonate->value);

        abort_unless($user->hasVerifiedEmail(), 403, 'Cannot impersonate a user with an unverified email.');

        session([
            'impersonate'  => $user->id,
            'impersonator' => auth()->id(),
        ]);

        Inertia::flash('toast', [
            'type'    => 'success',
            'message' => "Now impersonating {$user->name}.",
        ]);

        return to_route('dashboard');
    }

    public function stopImpersonation(): RedirectResponse
    {
        $impersonatorId = session('impersonator');

        session()->forget(['impersonate', 'impersonator']);

        if ($impersonatorId) {
            auth()->loginUsingId($impersonatorId);
        }

        return to_route('admin.users.index');
    }
}
