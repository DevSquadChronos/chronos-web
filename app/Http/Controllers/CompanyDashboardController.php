<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Dashboard\ListSecurityItems;
use App\Actions\Dashboard\RankCompanyProjects;
use App\Actions\Dashboard\ResolveCompanyDashboardQuery;
use App\Actions\Dashboard\ResolveGetStartedChecklist;
use App\DTO\Dashboard\CompanyDashboardQueryDTO;
use App\Enums\CompanyDashboardWidget;
use App\Http\Requests\Dashboard\CompanyDashboardRequest;
use App\Models\Organization;
use App\Models\Role;
use App\Models\SuspiciousActivityEvent;
use App\Models\User;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\Response;

class CompanyDashboardController
{
    public function index(CompanyDashboardRequest $request, ResolveCompanyDashboardQuery $resolveQuery, ResolveGetStartedChecklist $checklist, ListSecurityItems $listSecurityItems, RankCompanyProjects $rankProjects): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user = $request->user();

        $query = $resolveQuery->handle($organization, $request);

        $canViewSecurityEvents = $user->can('viewAny', SuspiciousActivityEvent::class);

        return Inertia::render('dashboard/company', [
            'period'           => $query->window->period,
            'window'           => [...$query->window->toArray(), 'days' => count($query->window->days())],
            'timezone'         => $query->window->timezone,
            'previous'         => ['startDate' => $query->previous->startDate, 'endDate' => $query->previous->endDate],
            'filters'          => ['role' => $query->roleSlug],
            'roles'            => fn() => $this->rolesWithMembers($organization, $query),
            'companyName'      => $organization->name,
            'getStarted'       => fn() => $checklist->handle($user, $organization),
            'timeByProjectAll' => Inertia::optional(fn() => $rankProjects->handle($query, null)),
            ...$this->deferredWidgets($query, $canViewSecurityEvents),
            ...($canViewSecurityEvents ? [
                'securityItems' => Inertia::scroll(fn() => $listSecurityItems->handle($query))
                    ->matchOn('data.id')
                    ->defer('securityItems'),
            ] : []),
        ]);
    }

    /** @return list<array{slug: string, name: string}> */
    private function rolesWithMembers(Organization $organization, CompanyDashboardQueryDTO $query): array
    {
        /** @var list<array{slug: string, name: string}> $roles */
        $roles = Role::query()
            ->where('roles.organization_id', $organization->id)
            ->whereExists(fn($members) => $members
                ->from('organization_user')
                ->whereColumn('organization_user.role_id', 'roles.id')
                ->where('organization_user.organization_id', $organization->id)
                ->when($query->scopeUserIds !== null, fn($scoped) => $scoped->whereIn('organization_user.user_id', $query->scopeUserIds ?? [])))
            ->orderBy('roles.name')
            ->toBase()
            ->select(['roles.slug', 'roles.name'])->get()
            ->map(fn(object $role) => ['slug' => (string) $role->slug, 'name' => (string) $role->name])
            ->all();

        return $roles;
    }

    /**
     * The Risk widget counts external devices, which is security data, so it is only sent with view security events.
     *
     * @return array<string, DeferProp>
     */
    private function deferredWidgets(CompanyDashboardQueryDTO $query, bool $canViewSecurityEvents): array
    {
        return collect(CompanyDashboardWidget::cases())
            ->reject(fn(CompanyDashboardWidget $widget) => $widget === CompanyDashboardWidget::Risk && !$canViewSecurityEvents)
            ->mapWithKeys(fn(CompanyDashboardWidget $widget) => [
                $widget->value => Inertia::defer(fn() => $widget->measure($query), $widget->group()),
            ])
            ->all();
    }
}
