<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Organization
 */
class OrganizationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'name'                  => $this->name,
            'slug'                  => $this->slug,
            'requireTwoFactor'      => $this->requiresTwoFactor(),
            'timezone'              => $this->resolvedTimezone(),
            'allowPtoRequests'      => $this->allowsPtoRequests(),
            'timeOffAllowanceHours' => $this->time_off_allowance_hours === null ? null : (float) $this->time_off_allowance_hours,
        ];
    }
}
