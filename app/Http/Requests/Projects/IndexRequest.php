<?php

declare(strict_types = 1);

namespace App\Http\Requests\Projects;

use App\Enums\ProjectsTab;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'tab'       => ['nullable', Rule::enum(ProjectsTab::class)],
            'search'    => ['nullable', 'string'],
            'members'   => ['nullable', 'array'],
            'members.*' => ['nullable'],
            'manager'   => ['nullable', 'integer'],
        ];
    }

    public function tab(): ProjectsTab
    {
        /** @var string|null $tab */
        $tab = $this->validated('tab');

        return ProjectsTab::tryFrom((string) $tab) ?? ProjectsTab::All;
    }
}
