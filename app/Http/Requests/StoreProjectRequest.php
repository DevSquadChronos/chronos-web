<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

class StoreProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Project::class);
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
                ->whereRaw('lower(name) = ?', [Str::lower($name)])
                ->value('name');

            if ($existing !== null) {
                $validator->errors()->add('name', "A project named \"{$existing}\" already exists.");
            }
        });
    }
}
