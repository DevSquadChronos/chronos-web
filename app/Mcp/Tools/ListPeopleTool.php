<?php

declare(strict_types = 1);

namespace App\Mcp\Tools;

use App\Actions\Dashboard\ResolveDashboardVisibility;
use App\Actions\Mcp\CanViewTeamTime;
use App\Models\Organization;
use App\Models\OrganizationUser;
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

#[Name('list-people')]
#[Description('Lists the organization members whose time the signed-in user can see, with their ids and roles. Like the dashboards: owners and admins see everyone and managers see the people on their projects, as long as their role can open the company or team dashboard; everyone else only sees themselves. Deactivated members are listed with isDeactivated true.')]
#[IsReadOnly]
class ListPeopleTool extends Tool
{
    public function handle(Request $request, ResolveDashboardVisibility $resolveDashboardVisibility, CanViewTeamTime $canViewTeamTime): ResponseFactory
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user       = $request->user();
        $visibility = $resolveDashboardVisibility->handle($organization, $user, !$canViewTeamTime->handle($organization, $user));

        /** @var array<int, string> $roleNames */
        $roleNames = $organization->roles()->pluck('name', 'id')->all();

        $people = $organization->users()
            ->when(!is_null($visibility->userIds), fn($query) => $query->whereIn('users.id', $visibility->userIds))
            ->orderBy('name')
            ->get(['users.id', 'users.name'])
            ->map(function (User $person) use ($roleNames): array {
                /** @var OrganizationUser $membership */
                $membership = $person->getRelation('pivot');

                return [
                    'id'            => $person->id,
                    'name'          => $person->name,
                    'role'          => $roleNames[(int) $membership->role_id] ?? null,
                    'isDeactivated' => !is_null($membership->deactivated_at),
                ];
            })
            ->all();

        return Response::structured([
            'scope'  => $visibility->scope->value,
            'people' => $people,
        ]);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
