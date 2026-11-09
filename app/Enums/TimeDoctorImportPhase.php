<?php

declare(strict_types = 1);

namespace App\Enums;

enum TimeDoctorImportPhase: string
{
    case Users       = 'users';
    case Projects    = 'projects';
    case Tasks       = 'tasks';
    case Worklogs    = 'worklogs';
    case Memberships = 'memberships';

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
}
