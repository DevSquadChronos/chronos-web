<?php

declare(strict_types = 1);

namespace App\Actions\Tracking;

use App\Models\AppUsage;
use App\Models\TrackingSession;
use Carbon\CarbonImmutable;

class RecordAppUsage
{
    /**
     * @param list<array{kind: string, identifier: string, seconds: int}> $entries
     */
    public function handle(TrackingSession $session, CarbonImmutable $capturedAt, array $entries): void
    {
        foreach ($entries as $entry) {
            AppUsage::query()->firstOrCreate(
                [
                    'tracking_session_id' => $session->id,
                    'kind'                => $entry['kind'],
                    'identifier'          => $entry['identifier'],
                    'captured_at'         => $capturedAt,
                ],
                ['seconds' => $entry['seconds']],
            );
        }
    }
}
