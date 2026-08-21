<?php

declare(strict_types = 1);

namespace App\Http\Requests\Projects;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;

class StoreJiraBoardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageIntegrations', $this->project());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'board_id'   => ['required', 'string', 'max:255'],
            'board_name' => ['required', 'string', 'max:255'],
        ];
    }

    private function project(): Project
    {
        /** @var Project $project */
        $project = $this->route('project');

        return $project;
    }
}
