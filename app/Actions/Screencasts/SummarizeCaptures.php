<?php

declare(strict_types = 1);

namespace App\Actions\Screencasts;

use App\DTO\TimeEntries\TimeSubjectDTO;
use App\Models\Screenshot;
use Carbon\CarbonImmutable;

class SummarizeCaptures
{
    /**
     * Counts the captures of a period and finds the busiest activity per local day in one aggregate query.
     *
     * Rows are grouped by 15-minute UTC slot: every timezone offset is a multiple of 15 minutes, so a slot never
     * straddles two local days and the slots fold into days without reading each capture.
     *
     * @return array{all: int, lowActivity: int, peaks: array<string, array{keystrokes: ?int, mouseMovements: ?int}>}
     */
    public function handle(TimeSubjectDTO $subject, CarbonImmutable $start, CarbonImmutable $end, string $timezone): array
    {
        $slots = Screenshot::query()
            ->capturedBy($subject->member->id, $subject->projectIds)
            ->capturedBetween($start, $end)
            ->toBase()
            ->selectRaw("DATE_FORMAT(captured_at, '%Y-%m-%d %H') as slot_hour")
            ->selectRaw('FLOOR(MINUTE(captured_at) / 15) as slot_quarter')
            ->selectRaw('COUNT(*) as captures')
            ->selectRaw('SUM(' . Screenshot::ACTIVITY_AVERAGE_SQL . ' < ?) as low_activity', [Screenshot::LOW_ACTIVITY_THRESHOLD])
            ->selectRaw('MAX(keystrokes) as keystrokes')
            ->selectRaw('MAX(mouse_movements) as mouse_movements')
            ->groupBy('slot_hour', 'slot_quarter')
            ->get();

        $summary = ['all' => 0, 'lowActivity' => 0, 'peaks' => []];

        foreach ($slots as $slot) {
            $summary['all'] += (int) $slot->captures;
            $summary['lowActivity'] += (int) $slot->low_activity;

            if (is_null($slot->keystrokes) && is_null($slot->mouse_movements)) {
                continue;
            }

            $day = CarbonImmutable::createFromFormat('Y-m-d H:i', sprintf('%s:%02d', $slot->slot_hour, (int) $slot->slot_quarter * 15), 'UTC')
                ->setTimezone($timezone)
                ->toDateString();

            $peak = data_get($summary['peaks'], $day, ['keystrokes' => null, 'mouseMovements' => null]);

            $summary['peaks'][$day] = [
                'keystrokes'     => $this->larger($peak['keystrokes'], $slot->keystrokes),
                'mouseMovements' => $this->larger($peak['mouseMovements'], $slot->mouse_movements),
            ];
        }

        return $summary;
    }

    private function larger(?int $current, int | string | null $candidate): ?int
    {
        if (is_null($candidate)) {
            return $current;
        }

        return max($current ?? 0, (int) $candidate);
    }
}
