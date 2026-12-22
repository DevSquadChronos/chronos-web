<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ResolvesRouteProject;
use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProjectRequest extends FormRequest
{
    use ResolvesRouteProject;

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->project());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        return [
            'name'        => ['required', 'string', 'max:255', $organization->unique('projects', 'name')->where('is_calendar', false)->ignore($this->project())],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
