<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Models\Role;
use Illuminate\Database\Eloquent\Builder;

class ResolveRoleNames
{
    /**
     * @param ?array<int, string> $roleSlugs
     * @return array<string, string>
     */
    public function handle(?array $roleSlugs): array
    {
        /** @var array<string, string> */
        return Role::query()
            ->when($roleSlugs, fn(Builder $query, array $slugs) => $query->whereIn('slug', $slugs))
            ->pluck('name', 'slug')
            ->all();
    }
}
