<?php

declare(strict_types = 1);

namespace App\Http\Middleware;

use App\Enums\Can;
use App\Enums\Language;
use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\PlatformSetting;
use App\Models\PtoRequest;
use App\Models\SuspiciousActivityEvent;
use App\Models\User;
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

    /** @var Collection<int, Organization>|null */
    private ?Collection $organizations = null;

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

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
            ],
            'can' => [
                'accessAdmin'        => fn(): bool => $user?->can(Can::AccessAdmin->value) ?? false,
                'createOrganization' => fn(): bool => PlatformSetting::current()->allow_organization_creation,
                'organization'       => fn(): array => $this->organizationPermissions($user),
            ],
            'impersonating'         => $request->session()->has('impersonate'),
            'notificationsCount'    => fn(): int => $user?->unreadNotifications()->count() ?? 0,
            'securityOpenEvents'    => fn(): ?int => $this->securityOpenEvents($user),
            'sidebarOpen'           => !$request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'organizations'         => fn(): array => $this->organizationsPayload($user),
            'currentOrganizationId' => fn(): ?int => $user?->current_organization_id,
            'locale'                => $user instanceof User ? $user->preferredLocale() : Language::default()->value,
            'availableLocales'      => array_map(
                fn(Language $language): array => ['value' => $language->value, 'label' => $language->label()],
                Language::cases(),
            ),
        ];
    }

    /** @return Collection<int, Organization> */
    private function organizations(?User $user): Collection
    {
        if ($this->organizations instanceof Collection) {
            return $this->organizations;
        }

        /** @var Collection<int, Organization> $organizations */
        $organizations = $user instanceof User
            ? $user->organizations()->wherePivotNull('deactivated_at')->orderBy('name')->get()
            : new Collection();

        return $this->organizations = $organizations;
    }

    /** @return array<int, array<string, mixed>> */
    private function organizationsPayload(?User $user): array
    {
        if (!$user instanceof User) {
            return [];
        }

        return $this->organizations($user)
            ->map(fn(Organization $organization) => [
                'id'       => $organization->id,
                'name'     => $organization->name,
                'slug'     => $organization->slug,
                'timezone' => $organization->resolvedTimezone(),
                'role'     => $user->organizationRoleName($organization, $organization->pivot->role_id),
            ])
            ->values()
            ->all();
    }

    private function currentOrganization(?User $user): ?Organization
    {
        /** @var Organization|null $currentOrganization */
        $currentOrganization = $this->organizations($user)->firstWhere('id', $user?->current_organization_id);

        return $currentOrganization;
    }

    /**
     * Filters the organization explicitly because this middleware also runs on pages outside the organization, where
     * the tenant scope is off.
     */
    private function securityOpenEvents(?User $user): ?int
    {
        $currentOrganization = $this->currentOrganization($user);

        if (!$currentOrganization instanceof Organization || !$user instanceof User || !$user->hasOrganizationPermission($currentOrganization, OrganizationPermission::ViewSecurityEvents)) {
            return null;
        }

        return SuspiciousActivityEvent::query()->where('organization_id', $currentOrganization->id)->open()->count();
    }

    /** @return array<string, bool> */
    private function organizationPermissions(?User $user): array
    {
        $currentOrganization = $this->currentOrganization($user);

        return [
            ...collect(OrganizationPermission::cases())
                ->mapWithKeys(fn(OrganizationPermission $permission) => [
                    Str::camel($permission->name) => $currentOrganization === null || !$user instanceof User
                        ? false
                        : $user->hasOrganizationPermission($currentOrganization, $permission),
                ])
                ->all(),
            'approveTimeOff' => $currentOrganization !== null
                && $user instanceof User
                && $user->can('viewApprovals', [PtoRequest::class, $currentOrganization]),
            'updateMonitoring' => $currentOrganization !== null
                && $user instanceof User
                && $user->can('updateMonitoring', $currentOrganization),
            'manageIntegrations' => $currentOrganization !== null
                && $user instanceof User
                && $user->can('manageIntegrations', $currentOrganization),
            'manageFeatures' => $currentOrganization !== null
                && $user instanceof User
                && $user->can('manageFeatures', $currentOrganization),
            'deleteOrganization' => $currentOrganization !== null
                && $user instanceof User
                && $user->can('delete', $currentOrganization),
            'viewCompanyInsights' => $currentOrganization !== null
                && $user instanceof User
                && $user->can('viewCompanyInsights', $currentOrganization),
            'manageWorkHours' => $currentOrganization !== null
                && $user instanceof User
                && $user->can('manageWorkHours', $currentOrganization),
            'viewReports' => $currentOrganization !== null
                && $user instanceof User
                && $user->can('viewReports', $currentOrganization),
            'requestTimeOff' => $currentOrganization !== null
                && $user instanceof User
                && $user->can('create', [PtoRequest::class, $currentOrganization]),
        ];
    }
}
