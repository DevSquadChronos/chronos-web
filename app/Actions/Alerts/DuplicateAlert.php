<?php

declare(strict_types = 1);

namespace App\Actions\Alerts;

use App\Models\Alert;
use Illuminate\Support\Str;

class DuplicateAlert
{
    public function handle(Alert $alert): Alert
    {
        $copy         = $alert->replicate();
        $copy->name   = Str::substr($alert->name, 0, 115) . ' copy';
        $copy->active = false;
        $copy->save();

        return $copy;
    }
}
