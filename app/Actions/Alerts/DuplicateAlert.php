<?php

declare(strict_types = 1);

namespace App\Actions\Alerts;

use App\Models\Alert;
use Illuminate\Support\Str;

class DuplicateAlert
{
    /**
     * Creates a paused copy of the alert with every setting, named "<name> copy" within the 120 character limit.
     */
    public function handle(Alert $alert): Alert
    {
        $copy         = $alert->replicate();
        $copy->name   = Str::substr($alert->name, 0, 115) . ' copy';
        $copy->active = false;
        $copy->save();

        return $copy;
    }
}
