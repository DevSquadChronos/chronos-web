<?php

declare(strict_types = 1);

namespace App\Builders;

use App\Models\TimeEntry;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Builder<TimeEntry>
 */
class TimeEntriesBuilder extends Builder
{
    public function forMemberDay(int $userId, CarbonInterface $from, CarbonInterface $to): self
    {
        return $this
            ->where('user_id', $userId)
            ->where('started_at', '>=', $from->format($this->getModel()->getDateFormat()))
            ->where('started_at', '<', $to->format($this->getModel()->getDateFormat()))
            ->orderBy('started_at')
            ->orderBy('id');
    }
}
