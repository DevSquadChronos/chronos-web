<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Actions\TimeDoctor\ConnectTimeDoctor;
use App\Actions\TimeDoctor\SelectTimeDoctorCompany;
use App\Http\Requests\Settings\ConnectTimeDoctorRequest;
use App\Http\Requests\Settings\SelectTimeDoctorCompanyRequest;
use App\Http\Resources\TimeDoctorImportResource;
use App\Models\Organization;
use App\Models\TimeDoctorConnection;
use App\Models\User;
use App\Services\TimeDoctor\Actions\Connection\ForgetPendingTimeDoctorConnection;
use App\Services\TimeDoctor\Exceptions\TimeDoctorConnectionFailed;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TimeDoctorIntegrationController
{
    use AuthorizesRequests;

    public function show(): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('manageIntegrations', $organization);

        $connection = TimeDoctorConnection::query()
            ->select([
                'id',
                'company_name',
                'email',
                'password',
                'connected_by_user_id',
                'import_started_by_user_id',
                'import_batch_id',
                'import_start_date',
                'import_summary',
                'created_at',
            ])
            ->with(['connectedBy:id,name', 'importStartedBy:id,name'])
            ->first();

        return Inertia::render('organization-settings/time-doctor-integration', [
            'timeDoctor' => $connection === null ? null : [
                'companyName'       => $connection->company_name,
                'connectedAt'       => $connection->created_at?->toIso8601ZuluString('millisecond'),
                'connectedBy'       => $connection->connectedBy?->name,
                'credentialsStored' => $connection->credentialsAreStored(),
            ],
            'timeDoctorImport' => $connection === null || TimeDoctorImportResource::stateFor($connection) === null ? null : new TimeDoctorImportResource($connection)->resolve(),
        ]);
    }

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

    public function selectCompany(SelectTimeDoctorCompanyRequest $request, SelectTimeDoctorCompany $selectTimeDoctorCompany): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $connection = $selectTimeDoctorCompany->handle($request->session(), $user, $request->validated('company_id'));
        } catch (TimeDoctorConnectionFailed $exception) {
            throw ValidationException::withMessages(['company_id' => $exception->getMessage()]);
        }

        $this->flashConnected($connection);

        return $this->redirect();
    }

    public function destroy(Request $request, ForgetPendingTimeDoctorConnection $forgetPending): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('manageIntegrations', $organization);

        $connection = TimeDoctorConnection::query()->firstOrFail();

        $connection->cancelImport();
        $connection->delete();

        $forgetPending->handle($request->session());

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
