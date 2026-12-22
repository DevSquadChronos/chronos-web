<?php

declare(strict_types = 1);

namespace App\Mcp\Tools;

use App\Actions\Dashboard\ResolveDashboardVisibility;
use App\Actions\Mcp\CanViewTeamTime;
use App\Builders\ProjectsBuilder;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list-projects')]
#[Description('Lists the Chronos projects the signed-in user can see, with their ids. Use the ids to filter the other tools.')]
#[IsReadOnly]
class ListProjectsTool extends Tool
{
    public function handle(Request $request, ResolveDashboardVisibility $resolveDashboardVisibility, CanViewTeamTime $canViewTeamTime): ResponseFactory
    {
        $request->validate(['include_archived' => ['nullable', 'boolean']]);

        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user       = $request->user();
        $visibility = $resolveDashboardVisibility->handle($organization, $user, !$canViewTeamTime->handle($organization, $user));

        $projects = Project::query()
            ->visibleTo($visibility->projectIds)
            ->withoutCalendar()
            ->when(!$request->get('include_archived', false), fn(ProjectsBuilder $query) => $query->whereNull('archived_at'))
            ->orderBy('name')
            ->get(['id', 'name', 'description', 'archived_at'])
            ->map(fn(Project $project): array => [
                'id'          => $project->id,
                'name'        => $project->name,
                'description' => $project->description,
                'isArchived'  => !is_null($project->archived_at),
            ])
            ->all();

        return Response::structured([
            'scope'    => $visibility->scope->value,
            'projects' => $projects,
        ]);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'include_archived' => $schema->boolean()->description('Include archived projects. Defaults to false.'),
        ];
    }
}
