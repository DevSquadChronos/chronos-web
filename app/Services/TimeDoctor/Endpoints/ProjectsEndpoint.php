<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Endpoints;

use App\Services\TimeDoctor\DTO\TimeDoctorProject;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use Generator;
use Illuminate\Support\LazyCollection;

class ProjectsEndpoint extends Endpoint
{
    /**
     * Lazily yields one list of projects per page: the active ones first, then the archived ones. Time Doctor
     * never returns archived projects in the default listing (`all=true` does not change that), they only
     * come back with `deleted=true`, so they need a pass of their own.
     *
     * @return LazyCollection<int, list<TimeDoctorProject>>
     *
     * @throws TimeDoctorException
     */
    public function list(string $token, string $companyId): LazyCollection
    {
        return LazyCollection::make(function () use ($token, $companyId): Generator {
            foreach ([['all' => 'true'], ['deleted' => 'true']] as $extraQuery) {
                foreach ($this->paginate('/api/1.0/projects', $token, $companyId, $extraQuery, TimeDoctorProject::fromArray(...)) as $page) {
                    yield $page;
                }
            }
        });
    }
}
