<?php

declare(strict_types = 1);

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

class MemberSeeder extends Seeder
{
    /** @var array<int, string> */
    private const array ASSIGNABLE_ROLES = [
        DefaultOrganizationRoles::ADMIN,
        DefaultOrganizationRoles::MANAGER,
        DefaultOrganizationRoles::MEMBER,
    ];

    private const int MEMBER_COUNT = 50;

    private const int PENDING_INVITATION_COUNT = 15;

    /** @var array<int, float> */
    private const array PART_TIME_WEEKLY_HOURS = [20, 30, 36];

    public function run(): void
    {
        /** @var Collection<int, Organization> $organizations */
        $organizations = Organization::query()->get();

        foreach ($organizations as $organization) {
            $this->seedOrganization($organization);
        }
    }

    private function seedOrganization(Organization $organization): void
    {
        /** @var Collection<int, User> $members */
        $members = User::factory()
            ->count(self::MEMBER_COUNT)
            ->create();

        $members->each(
            fn(User $member, int $index) => $organization->users()->attach(
                $member,
                [
                    'role_id'               => $organization->roleIdFor(fake()->randomElement(self::ASSIGNABLE_ROLES)),
                    'expected_weekly_hours' => self::PART_TIME_WEEKLY_HOURS[$index] ?? null,
                ]
            )
        );

        $this->seedPendingInvitations($organization);
    }

    private function seedPendingInvitations(Organization $organization): void
    {
        /** @var User $inviter */
        $inviter = $organization->users()->wherePivot('role_id', $organization->roleIdFor(DefaultOrganizationRoles::OWNER))->first()
            ?? $organization->users()->first();

        OrganizationInvitation::factory()
            ->count(self::PENDING_INVITATION_COUNT)
            ->create([
                'organization_id' => $organization->id,
                'role'            => fn() => fake()->randomElement(self::ASSIGNABLE_ROLES),
                'invited_by'      => $inviter->id,
                'expires_at'      => fn() => fake()->boolean()
                    ? now()->subDays(fake()->numberBetween(1, 14))
                    : now()->addDays(fake()->numberBetween(1, 14)),
            ]);
    }
}
