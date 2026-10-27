<?php

declare(strict_types = 1);

namespace App\Actions\Alerts;

use App\Models\Alert;

class CreateAlert
{
    /** @param array<string, mixed> $data */
    public function handle(array $data): Alert
    {
        return Alert::query()->create([...Alert::CLEARED_TRIGGER_AND_AUDIENCE, ...$data]);
    }
}
