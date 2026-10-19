<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Models\Organization;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreTaskRequest extends FormRequest
{
    public const string PROJECT_UNAVAILABLE_MESSAGE = 'The selected project is not available.';

    private ?Project $project = null;

    private bool $projectResolved = false;

    public function authorize(): bool
    {
        return $this->user()->can('view', $this->organization());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'title'        => ['required', 'string', 'max:255'],
            'description'  => ['nullable', 'string', 'max:1000'],
            'project_id'   => ['required', 'integer'],
            'assign_to_me' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('project_id')) {
                return;
            }

            if (!$this->project() instanceof Project) {
                $validator->errors()->add('project_id', self::PROJECT_UNAVAILABLE_MESSAGE);
            }
        });
    }

    public function organization(): Organization
    {
        /** @var Organization $organization */
        $organization = $this->route('organization');

        return $organization;
    }

    /**
     * The chosen project, as long as it is live and the caller belongs to it.
     */
    public function project(): ?Project
    {
        if (!$this->projectResolved) {
            $this->project = Project::query()
                ->liveForMember($this->user()->id)
                ->whereKey($this->integer('project_id'))
                ->first();

            $this->projectResolved = true;
        }

        return $this->project;
    }

    public function assignToMe(): bool
    {
        return $this->boolean('assign_to_me', true);
    }

    /**
     * The caller's current calendar day in their own timezone.
     */
    public function today(): string
    {
        return CarbonImmutable::now($this->user()->resolvedTimezone())->toDateString();
    }
}
