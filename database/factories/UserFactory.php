<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Enums\Can;
use App\Enums\Language;
use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\RecoveryCode;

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
            // Nullable columns are listed so a created user carries them, as one read from the database does.
            'current_organization_id'   => null,
            'timezone'                  => null,
            'avatar'                    => null,
            'avatar_path'               => null,
            'two_factor_secret'         => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at'   => null,
        ];
    }

    public function speaking(Language $language): static
    {
        return $this->state(fn(array $attributes) => ['language' => $language]);
    }

    public function unverified(): static
    {
        return $this->state(fn(array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function withUploadedAvatar(string $path = 'avatars/1/test.webp'): static
    {
        return $this->state(fn(array $attributes) => [
            'avatar_path' => $path,
        ]);
    }

    public function withTwoFactor(string $secret = 'JBSWY3DPEHPK3PXP'): static
    {
        return $this->withPendingTwoFactor($secret)->state(fn(array $attributes) => [
            'two_factor_confirmed_at' => now(),
        ]);
    }

    public function withPendingTwoFactor(string $secret = 'JBSWY3DPEHPK3PXP'): static
    {
        return $this->state(fn(array $attributes) => [
            'two_factor_secret'         => Fortify::currentEncrypter()->encrypt($secret),
            'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode(
                Collection::times(8, fn() => RecoveryCode::generate())->all()
            )),
            'two_factor_confirmed_at' => null,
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

    public function withOrganization(?string $name = null, string $role = DefaultOrganizationRoles::OWNER): static
    {
        return $this->afterCreating(function (User $user) use ($name, $role): void {
            $organization = Organization::factory()->create(
                $name === null ? [] : ['name' => $name]
            );

            $organization->users()->attach($user, ['role_id' => $organization->roleIdFor($role)]);

            $user->update(['current_organization_id' => $organization->id]);
        });
    }

    public function withOrganizationPermission(OrganizationPermission $permission): static
    {
        return $this->afterCreating(function (User $user) use ($permission): void {
            $organization = Organization::query()->findOrFail($user->current_organization_id);

            $organization->roles()
                ->whereKey($user->organizationRole($organization)?->id)
                ->firstOrFail()
                ->rolePermissions()
                ->firstOrCreate(['permission' => $permission->value]);

            $user->refreshOrganizationPermissions($organization);
        });
    }
}
