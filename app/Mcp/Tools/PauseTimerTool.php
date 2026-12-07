<?php

declare(strict_types = 1);

namespace App\Mcp\Tools;

use App\Actions\Tracking\SendTimerCommand;
use App\Enums\TrackingCommandAction;
use App\Mcp\Tools\Concerns\AnswersTimerCommands;
use App\Mcp\Tools\Concerns\LimitsActions;
use App\Models\Organization;
use App\Models\User;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('pause-timer')]
#[Description('Pauses the signed-in user\'s running timer in their Chronos desktop app. The time tracked so far is kept. Chronos has no separate stop: pausing is how a timer stops. Only works while the desktop app is open and signed in; it waits up to about 15 seconds for the app to answer.')]
#[IsDestructive(false)]
#[IsIdempotent]
class PauseTimerTool extends Tool
{
    use AnswersTimerCommands;
    use LimitsActions;

    public function handle(Request $request, SendTimerCommand $sendTimerCommand): ResponseFactory
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user = $request->user();

        if ($this->tooManyActions($user)) {
            return Response::make(Response::error($this->tooManyActionsMessage()));
        }

        return $this->timerCommandAnswer($sendTimerCommand->handle($organization, $user, TrackingCommandAction::Pause));
    }
}
