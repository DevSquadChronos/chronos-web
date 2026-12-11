<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<OrganizationInvitation> */
class OrganizationInvitationFactory extends Factory
{
    use InheritsOrganization;

    protected $model = OrganizationInvitation::class;

    public function definition(): array
    {
        return [
            'organization_id' => fn() => $this->currentOrganizationId(),
            'email'           => fake()->unique()->safeEmail(),
            'role'            => DefaultOrganizationRoles::MEMBER,
            'invited_by'      => User::factory(),
            'token'           => OrganizationInvitation::generateToken(),
            'expires_at'      => now()->addDays(7),
        ];
    }
}
