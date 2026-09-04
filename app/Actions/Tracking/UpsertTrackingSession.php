<?php

declare(strict_types = 1);

namespace App\Actions\Tracking;

use App\Enums\TrackingSessionStatus;
use App\Models\TrackingSession;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class UpsertTrackingSession
{
    /**
     * @param array{
     *     client_session_id: string,
     *     task_id: int,
     *     started_at: Carbon,
     *     ended_at: ?Carbon,
     *     status: TrackingSessionStatus,
     *     periods: array<int, array{started_at: Carbon, ended_at: ?Carbon}>
     * } $state
     */
    public function handle(User $member, array $state): TrackingSession
    {
        return DB::transaction(function () use ($member, $state): TrackingSession {
            $session = TrackingSession::query()->updateOrCreate(
                ['client_session_id' => $state['client_session_id']],
                [
                    'user_id'          => $member->id,
                    'task_id'          => $state['task_id'],
                    'started_at'       => $state['started_at'],
                    'ended_at'         => $state['ended_at'],
                    'status'           => $state['status'],
                    'duration_seconds' => $this->durationInSeconds($state['periods']),
                ]
            );

            $session->periods()->delete();
            $session->periods()->createMany($state['periods']);

            return $session;
        });
    }

    /**
     * The open period of a running session is deliberately excluded, so replaying
     * the same payload always yields the same duration.
     *
     * @param array<int, array{started_at: Carbon, ended_at: ?Carbon}> $periods
     */
    private function durationInSeconds(array $periods): int
    {
        $closed = array_filter($periods, fn(array $period): bool => $period['ended_at'] instanceof Carbon);

        return (int) array_sum(array_map(
            fn(array $period): int => (int) $period['started_at']->diffInSeconds($period['ended_at']),
            $closed
        ));
    }
}
