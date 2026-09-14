<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Models\Organization;
use App\Models\User;

class BuildProjectFilterOptions
{
    /**
     * @return array{
     *     managerOptions: array<int, array{value: string, label: string, avatar: ?string}>,
     *     memberOptions: array<int, array{value: string, label: string, avatar: ?string}>,
     * }
     */
    public function handle(Organization $organization): array
    {
        $options = $organization->users()
            ->wherePivotNull('deactivated_at')
            ->orderBy('name')
            ->get()
            ->map(fn(User $user) => [
                'value'  => (string) $user->id,
                'label'  => $user->name,
                'avatar' => $user->avatar,
            ])
            ->all();

        return [
            'managerOptions' => $options,
            'memberOptions'  => $options,
        ];
    }
}
