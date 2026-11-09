<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions;

use App\Enums\TimeDoctorImportPhase;
use App\Models\TimeDoctorImport;
use App\Services\TimeDoctor\TimeDoctorImportPhases;
use Illuminate\Support\Facades\DB;

class AdvanceTimeDoctorImport
{
    public function __construct(private readonly CompleteTimeDoctorImport $completeImport) {}

    /**
     * Moves the phase pointer past `$from` with a compare-and-set, so exactly one caller advances
     * when several window jobs and the phase runner race for it.
     *
     * @return bool true when this call moved the pointer and a next phase remains to be queued
     */
    public function handle(TimeDoctorImport $import, TimeDoctorImportPhase $from): bool
    {
        $next = TimeDoctorImportPhases::after($from);

        $moved = TimeDoctorImport::query()
            ->whereKey($import->id)
            ->where('current_phase', $from->value)
            ->update([
                'current_phase'   => $next?->value,
                'completed_steps' => DB::raw('completed_steps + 1'),
            ]);

        if ($moved === 0) {
            return false;
        }

        $import->refresh();

        if (!$next instanceof TimeDoctorImportPhase) {
            $this->completeImport->handle($import);

            return false;
        }

        return true;
    }
}
