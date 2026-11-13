<?php

declare(strict_types = 1);

namespace Tests\Support;

use App\Models\Organization;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/**
 * Helpers shared only by the Today tab tests.
 */
final class TodayReport
{
    /** @param array<string, mixed> $query */
    public static function url(Organization | string $organization, array $query = []): string
    {
        $slug = $organization instanceof Organization ? $organization->slug : $organization;

        return route('reports.index', ['organization' => $slug, 'tab' => 'today', ...$query]);
    }

    /**
     * The deferred `today` rows of the Reports page, fetched the way the Today tab polls them.
     *
     * @param array<string, mixed> $query
     * @return array<int, array<string, mixed>>
     */
    public static function rows(User $viewer, array $query = [], ?Organization $organization = null): array
    {
        actingAs($viewer);

        $url  = self::url($organization ?? $viewer->currentOrganization, $query);
        $page = get($url)->viewData('page');

        /** @var array<int, array<string, mixed>> $rows */
        $rows = get($url, [
            'X-Inertia-Version'           => $page['version'],
            'X-Inertia-Partial-Component' => 'reports/index',
            'X-Inertia-Partial-Data'      => 'today',
        ])->viewData('page')['props']['today'];

        return $rows;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    public static function rowOf(array $rows, User $member): array
    {
        $row = collect($rows)->firstWhere('userId', $member->id);

        expect($row)->not->toBeNull();

        return $row;
    }

    public static function member(Organization $organization, string $name, ?string $timezone = null, string $role = DefaultOrganizationRoles::MEMBER): User
    {
        $user = User::factory()->create(['name' => $name, 'timezone' => $timezone]);

        $organization->users()->attach($user, ['role_id' => $organization->roleIdFor($role)]);

        return $user;
    }
}
