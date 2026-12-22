<?php

declare(strict_types = 1);

namespace App\Http\Requests\Projects;

use App\Http\Requests\Concerns\ResolvesRouteProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreTaskRequest extends FormRequest
{
    use ResolvesRouteProject;

    public function authorize(): bool
    {
        return $this->user()->can('manageTasks', $this->project());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'title'       => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->project()->isArchived()) {
                $validator->errors()->add('title', __('Tasks cannot be added to an archived project.'));
            }
        });
    }
}
