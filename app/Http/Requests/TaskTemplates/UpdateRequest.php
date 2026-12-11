<?php

declare(strict_types = 1);

namespace App\Http\Requests\TaskTemplates;

use App\Models\Organization;
use App\Models\TaskTemplate;
use Illuminate\Validation\Rules\Unique;

class UpdateRequest extends StoreRequest
{
    #[\Override]
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->taskTemplate());
    }

    /** The edited template keeps its own name. */
    #[\Override]
    protected function uniqueNameRule(Organization $organization): Unique
    {
        return parent::uniqueNameRule($organization)->ignore($this->taskTemplate());
    }

    private function taskTemplate(): TaskTemplate
    {
        /** @var TaskTemplate $taskTemplate */
        $taskTemplate = $this->route('taskTemplate');

        return $taskTemplate;
    }
}
