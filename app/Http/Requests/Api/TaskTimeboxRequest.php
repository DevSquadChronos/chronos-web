<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Http\Requests\Concerns\ResolvesRouteOrganization;
use App\Models\Task;
use App\Models\Timebox;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class TaskTimeboxRequest extends FormRequest
{
    use ResolvesRouteOrganization;

    private ?Task $task = null;

    private ?Timebox $timebox = null;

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
     * The caller's own timebox on the task. Another member's is never found.
     */
    public function timebox(): Timebox
    {
        return $this->timebox ??= Timebox::query()
            ->whereBelongsTo($this->task())
            ->where('user_id', $this->user()->id)
            ->firstOrFail();
    }

    /**
     * The organization's current calendar day.
     */
    public function today(): string
    {
        return CarbonImmutable::now(tenant()->resolvedTimezone())->toDateString();
    }
}
