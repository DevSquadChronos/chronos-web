<?php

declare(strict_types = 1);

namespace App\Http\Resources\Api\External;

use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Organization
 */
class OrganizationResource extends JsonResource
{
    /** Organizations have no timezone yet; the External API reports UTC like the stats endpoint. */
    public const string TIMEZONE = 'UTC';

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'       => $this->id,
            'slug'     => $this->slug,
            'name'     => $this->name,
            'timezone' => self::TIMEZONE,
        ];
    }
}
