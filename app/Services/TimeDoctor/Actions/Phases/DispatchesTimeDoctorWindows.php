<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Phases;

use App\Models\TimeDoctorImport;

/** A phase that fans out into independently queued windows instead of running inline. */
interface DispatchesTimeDoctorWindows
{
    /** Plans the windows idempotently and queues a job for every pending or failed one. */
    public function dispatch(TimeDoctorImport $import): void;
}
