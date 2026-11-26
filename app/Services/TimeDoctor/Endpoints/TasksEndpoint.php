<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Endpoints;

use App\Services\TimeDoctor\DTO\TimeDoctorTask;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use Illuminate\Support\LazyCollection;

class TasksEndpoint extends Endpoint
{
    /**
     * Lazily yields one list of tasks per page.
     *
     * @return LazyCollection<int, list<TimeDoctorTask>>
     *
     * @throws TimeDoctorException
     */
    public function list(string $token, string $companyId): LazyCollection
    {
        return $this->paginate('/api/1.0/tasks', $token, $companyId, [], TimeDoctorTask::fromArray(...));
    }
}
