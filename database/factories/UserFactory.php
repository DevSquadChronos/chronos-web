<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Enums\Can;
use App\Models\Organization;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name'              => fake()->name(),
            'email'             => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password'          => static::$password ??= Hash::make('password'),
            'remember_token'    => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn(array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /** @param Can|Can[] $permissions */
    public function can(Can | array $permissions): static
    {
        return $this->afterCreating(
            fn(User $user) => $user->givePermissionTo($permissions)
        );
    }

    public function asAdmin(): static
    {
        return $this->afterCreating(fn(User $user) => $user->givePermissionTo(Can::AccessAdmin));
    }

    public function withOrganization(?string $name = null, ?string $role = null): static
    {
        return $this->afterCreating(function (User $user) use ($name, $role) {
            $organization = Organization::factory()->create(
                $name === null ? [] : ['name' => $name]
            );

            if ($role === null || $role === DefaultOrganizationRoles::OWNER) {
                $organization->addOwner($user);
            } else {
                $organization->users()->attach($user, ['role' => $role]);
            }

            $user->update(['current_organization_id' => $organization->id]);
        });
    }
}
