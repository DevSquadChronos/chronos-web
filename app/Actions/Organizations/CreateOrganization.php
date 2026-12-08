<?php

declare(strict_types = 1);

namespace App\Actions\Organizations;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

class CreateOrganization
{
    /**
     * @param array<string, mixed> $attributes
     * @throws Throwable
     */
    public function handle(array $attributes, User $owner): Organization
    {
        return DB::transaction(function () use ($attributes, $owner): Organization {
            $organization = Organization::query()->create($attributes);

            $organization->addOwner($owner);

            return $organization;
        });
    }
}
