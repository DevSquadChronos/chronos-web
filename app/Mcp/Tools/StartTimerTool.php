<?php

declare(strict_types = 1);

namespace App\Mcp\Tools;

use App\Actions\Tracking\SendTimerCommand;
use App\Enums\TrackingCommandAction;
use App\Mcp\Tools\Concerns\AnswersTimerCommands;
use App\Mcp\Tools\Concerns\LimitsActions;
use App\Models\Organization;
use App\Models\Task;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('start-timer')]
#[Description('Starts the signed-in user\'s timer on a task in their Chronos desktop app. If another task of this organization is running, the desktop app pauses it first and keeps its time; a timer running in another organization is left alone and the request is refused. Only works while the desktop app is open and signed in; it waits up to about 15 seconds for the app to answer. Get the task_id from list-my-tasks.')]
#[IsDestructive(false)]
#[IsIdempotent]
class StartTimerTool extends Tool
{
    use AnswersTimerCommands;
    use LimitsActions;

    public function handle(Request $request, SendTimerCommand $sendTimerCommand): ResponseFactory
    {
        $request->validate(['task_id' => ['required', 'integer', 'min:1']]);

        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user = $request->user();

        $task = Task::query()
            ->inLiveProjectsForMember($user->id)
            ->whereKey((int) $request->get('task_id'))
            ->first();

        if (!$task instanceof Task) {
            return Response::make(Response::error('No task with this id in the user\'s task list. Use list-my-tasks to find it.'));
        }

        if ($this->tooManyActions($user)) {
            return Response::make(Response::error($this->tooManyActionsMessage()));
        }

        $command = $sendTimerCommand->handle($organization, $user, TrackingCommandAction::Start, $task);

        return $this->timerCommandAnswer($command, $task);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'task_id' => $schema->integer()->description('The task to track, from list-my-tasks.')->required(),
        ];
    }
}
