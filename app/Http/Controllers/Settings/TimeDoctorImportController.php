<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Http\Requests\Settings\StartTimeDoctorImportRequest;
use App\Models\Organization;
use App\Models\TimeDoctorImport;
use App\Models\User;
use App\Services\TimeDoctor\Actions\Import\ResumeTimeDoctorImport;
use App\Services\TimeDoctor\Actions\Import\StartTimeDoctorImport;
use App\Services\TimeDoctor\Exceptions\TimeDoctorImportRejected;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class TimeDoctorImportController
{
    use AuthorizesRequests;

    public function store(StartTimeDoctorImportRequest $request, StartTimeDoctorImport $startTimeDoctorImport): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $startDate = $request->validated('start_date');

        try {
            $startTimeDoctorImport->handle($user, is_string($startDate) ? CarbonImmutable::parse($startDate) : null);
        } catch (TimeDoctorImportRejected $exception) {
            throw ValidationException::withMessages(['import' => $exception->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Time Doctor import started')]);

        return $this->redirect();
    }

    public function resume(TimeDoctorImport $timeDoctorImport, ResumeTimeDoctorImport $resumeTimeDoctorImport): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('manageIntegrations', $organization);

        try {
            $resumeTimeDoctorImport->handle($timeDoctorImport);
        } catch (TimeDoctorImportRejected $exception) {
            throw ValidationException::withMessages(['import' => $exception->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Time Doctor import resumed')]);

        return $this->redirect();
    }

    private function redirect(): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        return to_route('integrations.time-doctor.show', ['organization' => $organization->slug]);
    }
}
