<?php

declare(strict_types = 1);

namespace App\Http\Middleware;

use App\Enums\Can;
use App\Enums\OrganizationPermission;
use App\Models\Organization;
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
        /** @var \Illuminate\Support\Collection<int, Organization>|null $organizations */
        $organizations = $request->user()?->organizations()->orderBy('name')->get();

        $currentOrganization = $organizations?->firstWhere('id', $request->user()->current_organization_id);

        $currentRole = $currentOrganization === null
            ? null
            : $request->user()?->organizationRole($currentOrganization);

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'can' => [
                'accessAdmin'  => $request->user()?->can(Can::AccessAdmin->value) ?? false,
                'organization' => collect(OrganizationPermission::cases())
                    ->mapWithKeys(fn(OrganizationPermission $permission) => [
                        Str::camel($permission->name) => $currentRole?->hasPermission($permission) ?? false,
                    ])
                    ->all(),
            ],
            'impersonating'      => $request->session()->has('impersonate'),
            'notificationsCount' => $request->user()?->unreadNotifications()->count() ?? 0,
            'sidebarOpen'        => !$request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'organizations'      => $organizations?->map(fn(Organization $organization) => [
                'id'   => $organization->id,
                'name' => $organization->name,
                'slug' => $organization->slug,
                'role' => $organization->pivot->role,
            ]) ?? [],
            'currentOrganizationId' => $request->user()?->current_organization_id,
        ];
    }
}
