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

    /** Cases are declared in run order; that order is the import order. */
    public static function first(): self
    {
        return self::cases()[0];
    }

    public static function total(): int
    {
        return count(self::cases());
    }

    public function next(): ?self
    {
        return self::cases()[array_search($this, self::cases(), true) + 1] ?? null;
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
}
