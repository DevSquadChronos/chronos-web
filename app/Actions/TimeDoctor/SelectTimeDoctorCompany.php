<?php

declare(strict_types = 1);

namespace App\Actions\TimeDoctor;

use App\Models\Organization;
use App\Models\TimeDoctorConnection;
use App\Models\User;
use App\Services\TimeDoctor\DTO\TimeDoctorCompany;
use App\Services\TimeDoctor\Exceptions\TimeDoctorConnectionFailed;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorTokenExpiredException;
use App\Services\TimeDoctor\PendingTimeDoctorConnectionStore;
use App\Services\TimeDoctor\TimeDoctorService;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Log;

class SelectTimeDoctorCompany
{
    public function __construct(
        private readonly TimeDoctorService $timeDoctor,
        private readonly PendingTimeDoctorConnectionStore $pendingConnections,
        private readonly SaveTimeDoctorConnection $saveConnection,
    ) {}

    /** @throws TimeDoctorConnectionFailed */
    public function handle(Session $session, User $user, string $companyId): TimeDoctorConnection
    {
        $pending = $this->pendingConnections->get($session, $user) ?? throw TimeDoctorConnectionFailed::signInExpired();

        if (!in_array($companyId, array_map(fn(TimeDoctorCompany $company) => $company->id, $pending->companies), true)) {
            throw TimeDoctorConnectionFailed::notAdminOfCompany();
        }

        try {
            $authorization = $this->timeDoctor->authorization($pending->token);
        } catch (TimeDoctorTokenExpiredException $exception) {
            $this->pendingConnections->forget($session);

            throw TimeDoctorConnectionFailed::fromClient($exception);
        } catch (TimeDoctorException $exception) {
            $this->logFailure($exception);

            throw TimeDoctorConnectionFailed::fromClient($exception);
        }

        $company = $authorization->company($companyId);

        if (!$company instanceof TimeDoctorCompany || !$company->isAdmin()) {
            throw TimeDoctorConnectionFailed::notAdminOfCompany();
        }

        $connection = $this->saveConnection->handle($user, $pending, $company);

        $this->pendingConnections->forget($session);

        return $connection;
    }

    private function logFailure(TimeDoctorException $exception): void
    {
        /** @var Organization $organization */
        $organization = tenant();

        Log::warning('Time Doctor connect failed', [
            'organization_id' => $organization->id,
            'exception'       => $exception::class,
            'status'          => $exception->status,
        ]);
    }
}
