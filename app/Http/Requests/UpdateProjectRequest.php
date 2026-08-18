<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

class UpdateProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->project());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name'        => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $name = $this->input('name');

            if (!is_string($name) || $name === '') {
                return;
            }

            $existing = Project::query()
                ->whereKeyNot($this->project()->getKey())
                ->whereRaw('lower(name) = ?', [Str::lower($name)])
                ->value('name');

            if ($existing !== null) {
                $validator->errors()->add('name', "A project named \"{$existing}\" already exists.");
            }
        });
    }

    /**
     * Clearing the description textarea submits an empty string, which would
     * otherwise persist as '' rather than null and render as a blank cell
     * instead of an em dash.
     */
    protected function prepareForValidation(): void
    {
        $description = $this->input('description');

        if (is_string($description) && trim($description) === '') {
            $this->merge(['description' => null]);
        }
    }

    private function project(): Project
    {
        /** @var Project $project */
        $project = $this->route('project');

        return $project;
    }
}
