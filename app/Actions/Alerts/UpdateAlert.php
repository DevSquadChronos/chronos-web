<?php

declare(strict_types = 1);

namespace App\Actions\Alerts;

use App\Models\Alert;

class UpdateAlert
{
    /**
     * Saves the alert's new settings. Columns its type or audience no longer uses are cleared,
     * and whether it is active never changes here.
     *
     * @param array<string, mixed> $data
     */
    public function handle(Alert $alert, array $data): Alert
    {
        $alert->update([...Alert::CLEARED_TRIGGER_AND_AUDIENCE, ...$data]);

        return $alert;
    }
}
