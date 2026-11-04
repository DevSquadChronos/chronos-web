<?php

declare(strict_types = 1);

namespace App\Builders;

use App\Enums\AlertType;
use App\Models\Alert;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Builder<Alert>
 */
class AlertsBuilder extends Builder
{
    public function forAlertsListing(?bool $active, ?AlertType $type, ?string $search): self
    {
        return $this
            ->when($active === true, fn(self $query) => $query->active())
            ->when($active === false, fn(self $query) => $query->paused())
            ->when($type, fn(self $query, AlertType $type) => $query->where('type', $type))
            ->when($search, fn(self $query, string $search) => $query->search($search))
            ->latest()
            ->orderByDesc('id');
    }
}
