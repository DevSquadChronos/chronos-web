<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Actions\TimeDoctor\ConnectTimeDoctor;
use App\Http\Requests\Settings\ConnectTimeDoctorRequest;
use App\Http\Requests\Settings\SelectTimeDoctorCompanyRequest;
use App\Models\Organization;
use App\Models\TimeDoctorConnection;
use App\Models\User;
use App\Services\TimeDoctor\Exceptions\TimeDoctorConnectionFailed;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class TimeDoctorIntegrationController
{
    use AuthorizesRequests;

    public function connect(ConnectTimeDoctorRequest $request, ConnectTimeDoctor $connectTimeDoctor): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $connection = $connectTimeDoctor->handle(
                $request->session(),
                $user,
                $request->validated('email'),
                $request->validated('password'),
            );
        } catch (TimeDoctorConnectionFailed $exception) {
            throw ValidationException::withMessages(['email' => $exception->getMessage()]);
        }

        if ($connection instanceof TimeDoctorConnection) {
            $this->flashConnected($connection);
        }

        return $this->redirect();
    }

    public function selectCompany(SelectTimeDoctorCompanyRequest $request, ConnectTimeDoctor $connectTimeDoctor): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $connection = $connectTimeDoctor->selectCompany($request->session(), $user, $request->validated('company_id'));
        } catch (TimeDoctorConnectionFailed $exception) {
            throw ValidationException::withMessages(['company_id' => $exception->getMessage()]);
        }

        $this->flashConnected($connection);

        return $this->redirect();
    }

    public function destroy(Request $request, ConnectTimeDoctor $connectTimeDoctor): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('manageIntegrations', $organization);

        TimeDoctorConnection::query()->firstOrFail()->delete();

        $connectTimeDoctor->forgetPending($request->session());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Time Doctor disconnected')]);

        return $this->redirect();
    }

    private function flashConnected(TimeDoctorConnection $connection): void
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Time Doctor connected to :company', ['company' => $connection->company_name])]);
    }

    private function redirect(): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        return to_route('integrations.index', ['organization' => $organization->slug]);
    }
}
