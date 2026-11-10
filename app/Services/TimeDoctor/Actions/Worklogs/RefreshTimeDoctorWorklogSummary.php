<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Worklogs;

use App\Models\TimeDoctorImport;
use Illuminate\Support\Facades\DB;

class RefreshTimeDoctorWorklogSummary
{
    /**
     * Rewrites `summary.worklogs` from the window rows. Windows finish concurrently, so the sum is
     * recomputed under a row lock instead of incremented.
     */
    public function handle(TimeDoctorImport $import): void
    {
        DB::transaction(function () use ($import): void {
            $locked = TimeDoctorImport::query()->lockForUpdate()->findOrFail($import->id);

            $totals = $locked->windows()
                ->selectRaw('COALESCE(SUM(created), 0) as created, COALESCE(SUM(updated), 0) as updated, COALESCE(SUM(skipped), 0) as skipped, COALESCE(SUM(failed), 0) as failed')
                ->toBase()
                ->first();

            $summary             = $locked->summary ?? [];
            $summary['worklogs'] = [
                'created' => (int) ($totals->created ?? 0),
                'updated' => (int) ($totals->updated ?? 0),
                'skipped' => (int) ($totals->skipped ?? 0),
                'failed'  => (int) ($totals->failed ?? 0),
            ];

            $locked->update(['summary' => $summary]);
        });

        $import->refresh();
    }
}
