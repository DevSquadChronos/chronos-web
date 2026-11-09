<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor;

use App\Enums\TimeDoctorImportPhase;
use App\Services\TimeDoctor\Actions\DispatchesTimeDoctorWindows;
use App\Services\TimeDoctor\Actions\ImportsTimeDoctorPhase;
use App\Services\TimeDoctor\Actions\ImportTimeDoctorMemberships;
use App\Services\TimeDoctor\Actions\ImportTimeDoctorProjects;
use App\Services\TimeDoctor\Actions\ImportTimeDoctorTasks;
use App\Services\TimeDoctor\Actions\ImportTimeDoctorUsers;
use App\Services\TimeDoctor\Actions\ImportTimeDoctorWorklogs;

final class TimeDoctorImportPhases
{
    /**
     * Ordered registry, keyed by phase value. A new phase is one class plus one entry here.
     *
     * @return array<string, class-string<ImportsTimeDoctorPhase | DispatchesTimeDoctorWindows>>
     */
    public static function ordered(): array
    {
        return [
            TimeDoctorImportPhase::Users->value       => ImportTimeDoctorUsers::class,
            TimeDoctorImportPhase::Projects->value    => ImportTimeDoctorProjects::class,
            TimeDoctorImportPhase::Tasks->value       => ImportTimeDoctorTasks::class,
            TimeDoctorImportPhase::Worklogs->value    => ImportTimeDoctorWorklogs::class,
            TimeDoctorImportPhase::Memberships->value => ImportTimeDoctorMemberships::class,
        ];
    }

    public static function first(): TimeDoctorImportPhase
    {
        return TimeDoctorImportPhase::from(array_key_first(self::ordered()));
    }

    public static function after(TimeDoctorImportPhase $phase): ?TimeDoctorImportPhase
    {
        $keys     = array_keys(self::ordered());
        $position = array_search($phase->value, $keys, true);

        if ($position === false || !isset($keys[$position + 1])) {
            return null;
        }

        return TimeDoctorImportPhase::from($keys[$position + 1]);
    }

    public static function importerFor(TimeDoctorImportPhase $phase): ImportsTimeDoctorPhase | DispatchesTimeDoctorWindows
    {
        return resolve(self::ordered()[$phase->value]);
    }
}
