<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Models\Organization;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class TaskPinRequest extends FormRequest
{
    private ?Task $task = null;

    public function authorize(): bool
    {
        return $this->user()->can('view', $this->organization());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [];
    }

    public function organization(): Organization
    {
        /** @var Organization $organization */
        $organization = $this->route('organization');

        return $organization;
    }

    /**
     * The task, as long as the caller can see it in their own task list.
     */
    public function task(): Task
    {
        return $this->task ??= Task::query()
            ->inLiveProjectsForMember($this->user()->id)
            ->whereKey((int) $this->route('taskId'))
            ->firstOrFail();
    }

    /**
     * The caller's current calendar day in their own timezone.
     */
    public function today(): string
    {
        return CarbonImmutable::now($this->user()->resolvedTimezone())->toDateString();
    }
}
