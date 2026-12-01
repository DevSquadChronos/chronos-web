<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Endpoints;

use App\Services\TimeDoctor\DTO\TimeDoctorUser;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use Illuminate\Support\LazyCollection;

class UsersEndpoint extends Endpoint
{
    /**
     * Lazily yields one list of users per page; a request happens only when a page is pulled.
     *
     * @return LazyCollection<int, list<TimeDoctorUser>>
     *
     * @throws TimeDoctorException
     */
    public function list(string $token, string $companyId): LazyCollection
    {
        return $this->paginate('/api/1.0/users', $token, $companyId, [], TimeDoctorUser::fromArray(...));
    }
}
