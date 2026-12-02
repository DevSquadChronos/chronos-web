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
            'jiraSprint'      => ['nullable', 'string', 'max:64'],
            'jiraSearch'      => ['nullable', 'string', 'max:100'],
        ];
    }

    public function jiraSprint(): ?string
    {
        /** @var string|null */
        return $this->validated('jiraSprint');
    }

    public function jiraSearch(): ?string
    {
        /** @var string|null */
        return $this->validated('jiraSearch');
    }

    public function availableSearch(): ?string
    {
        /** @var string|null */
        return $this->validated('availableSearch');
    }
}
