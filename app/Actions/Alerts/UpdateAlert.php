<?php

declare(strict_types = 1);

namespace App\Actions\Alerts;

use App\Models\Alert;

class UpdateAlert
{
    /** @param array<string, mixed> $data */
    public function handle(Alert $alert, array $data): Alert
    {
        $alert->update([...Alert::CLEARED_TRIGGER_AND_AUDIENCE, ...$data]);

        return $alert;
    }
}
