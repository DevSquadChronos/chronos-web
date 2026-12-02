<?php

declare(strict_types = 1);

namespace App\Actions\TimeDoctor;

use App\Models\Organization;
use App\Models\TimeDoctorConnection;
use App\Models\User;
use App\Services\TimeDoctor\Actions\Connection\ForgetPendingTimeDoctorConnection;
use App\Services\TimeDoctor\Actions\Connection\StorePendingTimeDoctorConnection;
use App\Services\TimeDoctor\DTO\TimeDoctorCompany;
use App\Services\TimeDoctor\DTO\TimeDoctorPendingConnection;
use App\Services\TimeDoctor\Exceptions\TimeDoctorConnectionFailed;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use App\Services\TimeDoctor\Facades\TimeDoctor;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Log;

class ConnectTimeDoctor
{
    public function __construct(
        private readonly StorePendingTimeDoctorConnection $storePending,
        private readonly ForgetPendingTimeDoctorConnection $forgetPending,
        private readonly SaveTimeDoctorConnection $saveConnection,
    ) {}

    /**
     * Signs in and saves the connection when exactly one company is eligible; otherwise keeps the
     * sign-in server-side and returns null so the admin can pick a company.
     *
     * @throws TimeDoctorConnectionFailed
     */
    public function handle(Session $session, User $user, string $email, string $password): ?TimeDoctorConnection
    {
        $this->forgetPending->handle($session);

        try {
            $token         = TimeDoctor::auth()->login($email, $password);
            $authorization = TimeDoctor::auth()->authorization($token->token);
        } catch (TimeDoctorException $exception) {
            $this->logFailure($exception);

            throw TimeDoctorConnectionFailed::fromClient($exception);
        }

        $eligible = array_values(array_filter($authorization->companies, fn(TimeDoctorCompany $company) => $company->isAdmin()));

        if ($eligible === []) {
            throw TimeDoctorConnectionFailed::noEligibleCompany();
        }

        $pending = new TimeDoctorPendingConnection($email, $password, $token->token, $token->expiresAt, $eligible);

        if (count($eligible) === 1) {
            return $this->saveConnection->handle($user, $pending, $eligible[0]);
        }

        $this->storePending->handle($session, $user, $pending);

        return null;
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
