<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api\External;

use App\Http\Resources\Api\External\OrganizationResource;
use App\Models\Organization;

class OrganizationController
{
    public function __invoke(): OrganizationResource
    {
        /** @var Organization $organization */
        $organization = tenant();

        return new OrganizationResource($organization);
    }
}
