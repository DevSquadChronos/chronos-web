<?php

declare(strict_types = 1);

namespace App\Http\Middleware;

use App\Enums\Can;
use App\Enums\OrganizationPermission;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    #[\Override]
    protected $rootView = 'app';

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        /** @var Collection<int, Organization>|null $organizations */
        $organizations = $user?->organizations()->orderBy('name')->get();

        /** @var Organization|null $currentOrganization */
        $currentOrganization = $organizations?->firstWhere('id', $user?->current_organization_id);

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
            ],
            'can' => [
                'accessAdmin'  => $user?->can(Can::AccessAdmin->value) ?? false,
                'organization' => [
                    ...collect(OrganizationPermission::cases())
                        ->mapWithKeys(fn(OrganizationPermission $permission) => [
                            Str::camel($permission->name) => $currentOrganization === null || $user === null
                                ? false
                                : $user->hasOrganizationPermission($currentOrganization, $permission),
                        ])
                        ->all(),
                    'updateMonitoring' => $currentOrganization !== null
                        && $user !== null
                        && $user->can('updateMonitoring', $currentOrganization),
                ],
            ],
            'impersonating'      => $request->session()->has('impersonate'),
            'notificationsCount' => $user?->unreadNotifications()->count() ?? 0,
            'sidebarOpen'        => !$request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'organizations'      => $organizations?->map(fn(Organization $organization) => [
                'id'   => $organization->id,
                'name' => $organization->name,
                'slug' => $organization->slug,
                'role' => $user?->organizationRole($organization)->name ?? $organization->pivot->role,
            ]) ?? [],
            'currentOrganizationId' => $user?->current_organization_id,
        ];
    }
}
