<?php

declare(strict_types = 1);

namespace App\Mcp\Tools;

use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list-time-entries')]
#[Description('Lists the signed-in user\'s own time entries that start on one day, in their timezone, with the id and version edit-time-entry needs. Times are in the user\'s timezone.')]
#[IsReadOnly]
class ListTimeEntriesTool extends Tool
{
    public function handle(Request $request): ResponseFactory
    {
        $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);

        /** @var User $user */
        $user     = $request->user();
        $timezone = $user->resolvedTimezone();
        $date     = trim((string) $request->get('date', '')) ?: CarbonImmutable::now($timezone)->toDateString();
        $from     = CarbonImmutable::createFromFormat('Y-m-d H:i:s', "{$date} 00:00:00", $timezone);

        $entries = TimeEntry::query()
            ->where('user_id', $user->id)
            ->where('started_at', '>=', $from->utc())
            ->where('started_at', '<', $from->addDay()->utc())
            ->with(['project:id,name', 'task:id,title'])
            ->orderBy('started_at')
            ->get(['id', 'project_id', 'task_id', 'source', 'started_at', 'ended_at', 'tracked_seconds', 'updated_at'])
            ->map(fn(TimeEntry $entry): array => [
                'id'             => $entry->id,
                'projectId'      => $entry->project_id,
                'projectName'    => $entry->project->name ?? null,
                'taskId'         => $entry->task_id,
                'taskTitle'      => $entry->task->title ?? null,
                'startedAt'      => $entry->started_at->copy()->setTimezone($timezone)->toRfc3339String(true),
                'endedAt'        => $entry->ended_at?->copy()->setTimezone($timezone)->toRfc3339String(true),
                'trackedSeconds' => $entry->tracked_seconds,
                'source'         => $entry->source->value,
                'isRunning'      => $entry->isRunning(),
                'version'        => $entry->updated_at?->toIso8601ZuluString('millisecond'),
            ])
            ->all();

        return Response::structured([
            'date'     => $date,
            'timezone' => $timezone,
            'entries'  => $entries,
        ]);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'date' => $schema->string()->format('date')->description('The day (YYYY-MM-DD) in the user\'s timezone. Defaults to today.'),
        ];
    }
}
