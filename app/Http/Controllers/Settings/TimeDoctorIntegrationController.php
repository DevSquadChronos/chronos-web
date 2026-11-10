<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Actions\TimeDoctor\ConnectTimeDoctor;
use App\Actions\TimeDoctor\SelectTimeDoctorCompany;
use App\Enums\TimeDoctorImportItemOutcome;
use App\Http\Requests\Settings\ConnectTimeDoctorRequest;
use App\Http\Requests\Settings\SelectTimeDoctorCompanyRequest;
use App\Http\Resources\TimeDoctorImportItemResource;
use App\Http\Resources\TimeDoctorImportResource;
use App\Models\Organization;
use App\Models\TimeDoctorConnection;
use App\Models\TimeDoctorImport;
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

    private const int ITEM_LIMIT = 100;

    public function show(): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('manageIntegrations', $organization);

        $connection = TimeDoctorConnection::query()->with('connectedBy:id,name')->first();
        $import     = TimeDoctorImport::query()->with('startedBy:id,name')->latest('id')->first();

        return Inertia::render('organization-settings/time-doctor-integration', [
            'timeDoctor' => $connection === null ? null : [
                'companyName'       => $connection->company_name,
                'connectedAt'       => $connection->created_at?->toIso8601ZuluString('millisecond'),
                'connectedBy'       => $connection->connectedBy?->name,
                'credentialsStored' => $connection->credentialsAreStored(),
            ],
            'timeDoctorImport'      => $import === null ? null : new TimeDoctorImportResource($import)->resolve(),
            'timeDoctorImportItems' => $import === null ? null : $this->importItems($import),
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

        TimeDoctorConnection::query()->firstOrFail()->delete();

        $forgetPending->handle($request->session());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Time Doctor disconnected')]);

        return $this->redirect();
    }

    /** @return array{skipped: array{items: list<array<string, mixed>>, total: int}, failed: array{items: list<array<string, mixed>>, total: int}} */
    private function importItems(TimeDoctorImport $import): array
    {
        $list = fn(TimeDoctorImportItemOutcome $outcome): array => [
            'items' => array_values(TimeDoctorImportItemResource::collection(
                $import->items()->where('outcome', $outcome)->orderBy('id')->limit(self::ITEM_LIMIT)->get(),
            )->resolve()),
            'total' => $import->items()->where('outcome', $outcome)->count(),
        ];

        return [
            'skipped' => $list(TimeDoctorImportItemOutcome::Skipped),
            'failed'  => $list(TimeDoctorImportItemOutcome::Failed),
        ];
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
