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
            'jiraPage'        => ['nullable', 'integer', 'min:1', 'max:1000'],
        ];
    }

    /**
     * Whether this is a partial reload that asks for the given prop (a full visit asks for every prop).
     */
    public function asksForProp(string $prop): bool
    {
        $partial = (string) $this->header('X-Inertia-Partial-Data');

        return $partial === '' || in_array($prop, explode(',', $partial), true);
    }

    public function jiraSprint(): ?string
    {
        /** @var string|null */
        return $this->validated('jiraSprint');
    }

    public function jiraPage(): int
    {
        return (int) ($this->validated('jiraPage') ?? 1);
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
