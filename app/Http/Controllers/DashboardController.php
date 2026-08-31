<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Dashboard\DashboardWidgets;
use App\Enums\DashboardScope;
use App\Http\Requests\DashboardRequest;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController
{
    public function __construct(private readonly DashboardWidgets $widgets) {}

    public function __invoke(DashboardRequest $request): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        return Inertia::render('dashboard', [
            'range'   => $request->range(),
            'scope'   => DashboardScope::Organization,
            'filters' => [
                'project' => $request->project() !== null ? (string) $request->project() : null,
                'role'    => $request->role(),
                'person'  => $request->person() !== null ? (string) $request->person() : null,
            ],
            'projectOptions' => $this->projectOptions(),
            'roleOptions'    => $this->roleOptions(),
            'personOptions'  => $this->personOptions($organization),
            ...$this->widgets->deferred($request->dashboardQuery()),
        ]);
    }

    /** @return array<int, array{value: string, label: string}> */
    private function projectOptions(): array
    {
        return Project::query()
            ->orderBy('name')
            ->get()
            ->map(fn(Project $project) => [
                'value' => (string) $project->id,
                'label' => $project->name,
            ])
            ->all();
    }

    /** @return array<int, array{value: string, label: string}> */
    private function roleOptions(): array
    {
        $definitions = DefaultOrganizationRoles::definitions();

        return collect(DefaultOrganizationRoles::builtIn())
            ->map(fn(string $slug) => [
                'value' => $slug,
                'label' => $definitions[$slug]['name'],
            ])
            ->all();
    }

    /** @return array{active: array<int, array{value: string, label: string, avatar: ?string}>, deactivated: array<int, array{value: string, label: string, avatar: ?string}>} */
    private function personOptions(Organization $organization): array
    {
        $toOptions = fn(Collection $users) => $users
            ->map(fn(User $user) => [
                'value'  => (string) $user->id,
                'label'  => $user->name,
                'avatar' => $user->avatar,
            ])
            ->all();

        return [
            'active'      => $toOptions($organization->users()->wherePivotNull('deactivated_at')->orderBy('name')->get()),
            'deactivated' => $toOptions($organization->users()->wherePivotNotNull('deactivated_at')->orderBy('name')->get()),
        ];
    }
}
