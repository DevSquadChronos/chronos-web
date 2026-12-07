<?php

declare(strict_types = 1);

namespace App\Actions\Tracking;

use App\Enums\TrackingCommandAction;
use App\Enums\TrackingCommandStatus;
use App\Events\TimerCommandIssued;
use App\Models\Organization;
use App\Models\Task;
use App\Models\TrackingCommand;
use App\Models\User;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Asks the member's desktop app to start or pause their timer and waits a few
 * seconds for its answer. A command no desktop app claimed in time expires, so
 * a desktop app opened later never runs it.
 */
class SendTimerCommand
{
    private const int WAIT_SECONDS = 10;

    private const int POLL_MILLISECONDS = 250;

    public function handle(Organization $organization, User $user, TrackingCommandAction $action, ?Task $task = null): TrackingCommand
    {
        $command = TrackingCommand::query()->create([
            'user_id'    => $user->id,
            'task_id'    => $task?->id,
            'action'     => $action,
            'status'     => TrackingCommandStatus::Pending,
            'expires_at' => now()->addSeconds(self::WAIT_SECONDS),
        ]);

        try {
            TimerCommandIssued::dispatch($command, $organization->slug);
        } catch (Throwable $exception) {
            report($exception);

            return $this->close($command, TrackingCommandStatus::Undelivered);
        }

        $this->awaitAnswer($command);

        return $this->close($command, TrackingCommandStatus::Expired);
    }

    private function awaitAnswer(TrackingCommand $command): void
    {
        $attempts      = intdiv(self::WAIT_SECONDS * 1000, self::POLL_MILLISECONDS);
        $graceAttempts = intdiv(TrackingCommand::CLAIMED_GRACE_SECONDS * 1000, self::POLL_MILLISECONDS);

        for ($attempt = 1; $attempt <= $attempts + $graceAttempts; $attempt++) {
            Sleep::for(self::POLL_MILLISECONDS)->milliseconds();

            $status = TrackingCommand::query()->whereKey($command->id)->value('status');

            if ($status === null || $status === TrackingCommandStatus::Completed) {
                return;
            }

            if ($attempt >= $attempts && $status === TrackingCommandStatus::Pending) {
                return;
            }
        }
    }

    /**
     * Ends a command still waiting for a desktop app with the given status and
     * returns its final state. A command deleted meanwhile (its member or task
     * was removed) comes back with that status without being saved.
     */
    private function close(TrackingCommand $command, TrackingCommandStatus $status): TrackingCommand
    {
        TrackingCommand::query()
            ->whereKey($command->id)
            ->where('status', TrackingCommandStatus::Pending)
            ->update(['status' => $status]);

        return $command->fresh() ?? tap($command, fn(TrackingCommand $gone) => $gone->status = $status);
    }
}
