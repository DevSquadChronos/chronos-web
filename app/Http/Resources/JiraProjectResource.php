<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\JiraProject;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin JiraProject
 */
class JiraProjectResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'               => $this->id,
            'key'              => $this->key,
            'name'             => $this->name,
            'isNew'            => $this->is_new,
            'chronosProjectId' => $this->project_id,
            'hoursPerPoint'    => $this->hours_per_point,
        ];
    }
}
