<?php

declare(strict_types = 1);

namespace App\Models\Traits;

use App\Enums\Can;
use App\Models\Permission;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Cache;

trait HandlePermissions
{
    use CachesPermissions;

    /**
     * @param  array<string|Can>|string|Can  $abilities
     * @param  array|mixed  $arguments
     */
    public function can(mixed $abilities, mixed $arguments = []): bool
    {
        if ($abilities instanceof Can) {
            $abilities = $abilities->value;
        }

        return parent::can($abilities, $arguments);
    }

    /**
     * @param  array<string|Can>|string|Can  $abilities
     * @param  array|mixed  $arguments
     */
    public function canAny($abilities, $arguments = []): bool
    {
        if ($abilities instanceof Can) {
            $abilities = $abilities->value;
        }

        if (is_iterable($abilities)) {
            foreach ($abilities as $ref => $ability) {
                if ($ability instanceof Can) {
                    $abilities[$ref] = $ability->value;
                }
            }
        }

        return app(Gate::class)->forUser($this)->any($abilities, $arguments);
    }

    /**
     * @return BelongsToMany<Permission, $this>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class);
    }

    /**
     * @param  Can|array<Can>  $permission
     */
    public function givePermissionTo(Can | array $permission): void
    {
        if (is_array($permission)) {
            foreach ($permission as $perm) {
                $this->givePermissionTo($perm);
            }

            return;
        }

        if ($this->hasPermissionTo($permission)) {
            return;
        }

        $this->permissions()->attach(Permission::query()->where('name', $permission->value)->firstOrFail());

        $this->refreshPermissionsCache();
    }

    public function hasPermissionTo(Can $permission): bool
    {
        /** @var array<string> $permissions */
        $permissions = app()->runningUnitTests()
            ? $this->storedPermissionNames()
            : Cache::remember(
                $this->permissionsCacheKey(),
                $this->rememberUntil(),
                fn(): array => $this->storedPermissionNames()
            );

        return in_array($permission->value, $permissions, true);
    }

    /** @param array<int, int> $permissions */
    public function syncPermissions(array $permissions): void
    {
        $this->permissions()->sync($permissions);

        $this->refreshPermissionsCache();
    }

    /** @return array<int, string> */
    private function storedPermissionNames(): array
    {
        return $this->permissions()->pluck('name')->all();
    }

    /**
     * Replaces the cached permission names with the stored ones. Tests read the database directly, so they skip it.
     */
    private function refreshPermissionsCache(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        Cache::forget($this->permissionsCacheKey());
        Cache::remember(
            $this->permissionsCacheKey(),
            $this->rememberUntil(),
            fn(): array => $this->storedPermissionNames()
        );
    }

    private function permissionsCacheKey(): string
    {
        return "user::$this->id::permissions";
    }
}
