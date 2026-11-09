<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Http\Requests\Settings\ResumeTimeDoctorImportRequest;
use App\Http\Requests\Settings\StartTimeDoctorImportRequest;
use App\Models\Organization;
use App\Models\TimeDoctorImport;
use App\Models\User;
use App\Services\TimeDoctor\Actions\ResumeTimeDoctorImport;
use App\Services\TimeDoctor\Actions\StartTimeDoctorImport;
use App\Services\TimeDoctor\Exceptions\TimeDoctorImportRejected;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class TimeDoctorImportController
{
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

    public function resume(ResumeTimeDoctorImportRequest $request, TimeDoctorImport $timeDoctorImport, ResumeTimeDoctorImport $resumeTimeDoctorImport): RedirectResponse
    {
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
