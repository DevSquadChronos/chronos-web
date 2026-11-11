<?php

declare(strict_types = 1);

namespace App\Enums;

use App\Services\TimeDoctor\Jobs\ImportTimeDoctorMemberships;
use App\Services\TimeDoctor\Jobs\ImportTimeDoctorProjects;
use App\Services\TimeDoctor\Jobs\ImportTimeDoctorTasks;
use App\Services\TimeDoctor\Jobs\ImportTimeDoctorUsers;
use App\Services\TimeDoctor\Jobs\ImportTimeDoctorWorklogs;
use Illuminate\Contracts\Queue\ShouldQueue;

enum TimeDoctorImportPhase: string
{
    case Users       = 'users';
    case Projects    = 'projects';
    case Tasks       = 'tasks';
    case Worklogs    = 'worklogs';
    case Memberships = 'memberships';

    /** Cases are declared in run order; that order is the import order. */
    public static function first(): self
    {
        return self::cases()[0];
    }

    public static function total(): int
    {
        return count(self::cases());
    }

    /** How many phases come before this one. */
    public function position(): int
    {
        return (int) array_search($this, self::cases(), true);
    }

    /** @return list<self> this phase and every later one, in run order */
    public function remaining(): array
    {
        return array_slice(self::cases(), $this->position());
    }

    public function entity(): TimeDoctorImportEntity
    {
        return match ($this) {
            self::Users       => TimeDoctorImportEntity::User,
            self::Projects    => TimeDoctorImportEntity::Project,
            self::Tasks       => TimeDoctorImportEntity::Task,
            self::Worklogs    => TimeDoctorImportEntity::TimeEntry,
            self::Memberships => TimeDoctorImportEntity::ProjectMember,
        };
    }

    /**
     * The job that imports this phase. The match is exhaustive, so a new phase without a job fails static analysis.
     *
     * @return class-string<ShouldQueue>
     */
    public function job(): string
    {
        return match ($this) {
            self::Users       => ImportTimeDoctorUsers::class,
            self::Projects    => ImportTimeDoctorProjects::class,
            self::Tasks       => ImportTimeDoctorTasks::class,
            self::Worklogs    => ImportTimeDoctorWorklogs::class,
            self::Memberships => ImportTimeDoctorMemberships::class,
        };
    }
}
