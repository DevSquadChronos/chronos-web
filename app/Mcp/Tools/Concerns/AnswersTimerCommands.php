<?php

declare(strict_types = 1);

namespace App\Mcp\Tools\Concerns;

use App\Enums\TrackingCommandOutcome;
use App\Enums\TrackingCommandStatus;
use App\Models\Task;
use App\Models\TrackingCommand;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

/**
 * Turns what the desktop app did with a start or pause request into the answer
 * the assistant gives the member. Task names are member-written text, so they
 * travel in their own field and never inside the message.
 */
trait AnswersTimerCommands
{
    protected function timerCommandAnswer(TrackingCommand $command, ?Task $task = null): ResponseFactory
    {
        return match ($command->status) {
            TrackingCommandStatus::Claimed     => $this->done('sent', 'The Chronos desktop app got the request but has not confirmed it yet. Check with get-timer in a moment.', $task),
            TrackingCommandStatus::Completed   => $this->outcomeAnswer($command->outcome, $task),
            TrackingCommandStatus::Undelivered => $this->failed('Chronos could not reach the desktop app right now. Try again in a moment.'),
            default                            => $this->failed('The Chronos desktop app did not answer. Ask the person to open the desktop app, sign in to this organization, and try again. The timer only runs in the desktop app.'),
        };
    }

    private function outcomeAnswer(?TrackingCommandOutcome $outcome, ?Task $task): ResponseFactory
    {
        return match ($outcome) {
            TrackingCommandOutcome::Started                 => $this->done('started', 'Started the timer on the task in the Chronos desktop app.', $task),
            TrackingCommandOutcome::AlreadyRunning          => $this->done('already_running', 'The timer was already running on the task.', $task),
            TrackingCommandOutcome::Paused                  => $this->done('paused', 'Paused the timer in the Chronos desktop app. The tracked time is kept.', $task),
            TrackingCommandOutcome::AlreadyPaused           => $this->done('already_paused', 'The timer was not running, so there was nothing to pause.', $task),
            TrackingCommandOutcome::UnknownTask             => $this->failed('The Chronos desktop app cannot find this task in its task list. Ask the person to refresh the task list in the desktop app and try again.'),
            TrackingCommandOutcome::OtherOrganization       => $this->failed('The timer in the Chronos desktop app belongs to another organization, so it was left alone. Ask the person to pause it in the desktop app first.'),
            TrackingCommandOutcome::ScreenRecordingRequired => $this->failed('The Chronos desktop app needs Screen Recording permission before it can track time. Ask the person to open the desktop app and allow it.'),
            TrackingCommandOutcome::IdlePromptOpen          => $this->failed('The Chronos desktop app is asking whether the person was working while away. Ask them to answer it in the desktop app, then try again.'),
            default                                         => $this->failed('The Chronos desktop app could not do this. Ask the person to check the desktop app and try again.'),
        };
    }

    private function done(string $status, string $message, ?Task $task): ResponseFactory
    {
        return Response::structured([
            'status'  => $status,
            'message' => $message,
            'task'    => $task instanceof Task ? ['id' => $task->id, 'title' => $task->title] : null,
        ]);
    }

    private function failed(string $message): ResponseFactory
    {
        return Response::make(Response::error($message));
    }
}
