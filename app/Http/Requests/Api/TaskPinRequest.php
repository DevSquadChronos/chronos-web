<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Http\Requests\Concerns\ResolvesRouteOrganization;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class TaskPinRequest extends FormRequest
{
    use ResolvesRouteOrganization;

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
     * The current calendar day in UTC.
     */
    public function today(): string
    {
        return CarbonImmutable::now('UTC')->toDateString();
    }
}
