<?php

declare(strict_types = 1);

namespace App\Http\Requests\Projects;

use Illuminate\Foundation\Http\FormRequest;

class ShowRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'availableSearch' => ['nullable', 'string'],
        ];
    }

    public function availableSearch(): ?string
    {
        /** @var string|null */
        return $this->validated('availableSearch');
    }
}
