<?php

declare(strict_types = 1);

namespace App\Http\Requests\Concerns;

use App\Models\Organization;

trait ResolvesRouteOrganization
{
    public function organization(): Organization
    {
        /** @var Organization $organization */
        $organization = $this->route('organization');

        return $organization;
    }
}
