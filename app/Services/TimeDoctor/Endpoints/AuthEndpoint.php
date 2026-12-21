<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Endpoints;

use App\Services\TimeDoctor\DTO\TimeDoctorAuthorization;
use App\Services\TimeDoctor\DTO\TimeDoctorToken;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorInvalidCredentialsException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorLoginLockedException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorRetryableException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorTokenExpiredException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorTwoFactorRequiredException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

class AuthEndpoint extends Endpoint
{
    private const string ERROR_TOTP_NEEDED = 'totpNeeded';

    private const string ERROR_TOO_MANY_FAILED_LOGIN = 'tooManyFailedLogin';

    /**
     * @throws TimeDoctorTwoFactorRequiredException
     * @throws TimeDoctorLoginLockedException
     * @throws TimeDoctorInvalidCredentialsException
     * @throws TimeDoctorRetryableException
     * @throws TimeDoctorException
     */
    public function login(string $email, string $password): TimeDoctorToken
    {
        $path = '/api/1.0/login';

        $response = $this->send(
            $path,
            fn(PendingRequest $request) => $request->post($path, [
                'email'       => $email,
                'password'    => $password,
                'permissions' => 'read',
            ]),
            fn(Response $response): bool => $this->errorCode($response) === self::ERROR_TOO_MANY_FAILED_LOGIN,
        );

        match ($this->errorCode($response)) {
            self::ERROR_TOTP_NEEDED           => throw TimeDoctorTwoFactorRequiredException::make($response->status()),
            self::ERROR_TOO_MANY_FAILED_LOGIN => throw TimeDoctorLoginLockedException::make($response->status()),
            default                           => null,
        };

        if ($response->failed()) {
            throw TimeDoctorInvalidCredentialsException::make($response->status());
        }

        return TimeDoctorToken::fromResponse($response);
    }

    /**
     * @throws TimeDoctorTokenExpiredException
     * @throws TimeDoctorRetryableException
     * @throws TimeDoctorException
     */
    public function authorization(string $token): TimeDoctorAuthorization
    {
        return TimeDoctorAuthorization::fromResponse($this->get('/api/1.0/authorization', $token));
    }

    private function errorCode(Response $response): ?string
    {
        foreach (['error', 'message'] as $key) {
            $value = $response->json($key);

            if (is_string($value)) {
                return $value;
            }
        }

        return null;
    }
}
