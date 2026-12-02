<?php

declare(strict_types = 1);

namespace App\Http\Resources\Api\External;

use App\Models\JiraProject;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Project
 */
class ProjectResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'        => $this->id,
            'name'      => $this->name,
            'slug'      => null,
            'archived'  => $this->isArchived(),
            'jira_keys' => $this->jiraProjects->map(fn(JiraProject $jiraProject) => $jiraProject->key)->sort()->values()->all(),
        ];
    }
}
