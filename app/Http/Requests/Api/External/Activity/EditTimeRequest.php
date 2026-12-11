<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api\External\Activity;

use App\Http\Requests\Api\External\Concerns\ValidatesTimeWindow;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Rules\Iso8601Instant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Validator;

class EditTimeRequest extends FormRequest
{
    use ValidatesTimeWindow;

    private const int MAX_ENTRY_HOURS = 24;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'user_id'    => ['required', 'integer', $this->memberRule()],
            'start'      => ['required', new Iso8601Instant()],
            'end'        => ['required', new Iso8601Instant()],
            'project_id' => ['required', 'integer', 'min:1'],
            'task_id'    => ['nullable', 'integer', 'min:1'],
            'reason'     => ['required', 'string', 'max:500'],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $this->validateRange($validator);
                $this->validateProjectAndTask($validator);
            },
        ];
    }

    public function member(): User
    {
        return User::query()->findOrFail($this->integer('user_id'));
    }

    public function start(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('start')->toString())->utc();
    }

    public function end(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('end')->toString())->utc();
    }

    public function projectId(): int
    {
        return $this->integer('project_id');
    }

    public function taskId(): ?int
    {
        return $this->filled('task_id') ? $this->integer('task_id') : null;
    }

    public function reason(): string
    {
        return $this->string('reason')->toString();
    }

    private function validateRange(Validator $validator): void
    {
        if ($this->end()->lessThanOrEqualTo($this->start())) {
            $validator->errors()->add('end', __('The time must end after it starts.'));

            return;
        }

        if ($this->end()->isFuture()) {
            $validator->errors()->add('end', __('The time cannot end in the future.'));

            return;
        }

        if ($this->start()->addHours(self::MAX_ENTRY_HOURS)->lessThan($this->end())) {
            $validator->errors()->add('end', __('The time cannot last more than :hours hours.', ['hours' => self::MAX_ENTRY_HOURS]));
        }
    }

    private function validateProjectAndTask(Validator $validator): void
    {
        $assigned = Project::query()
            ->whereKey($this->projectId())
            ->whereNull('archived_at')
            ->whereIn('id', DB::table('project_user')
                ->where('organization_id', tenant()?->getTenantKey())
                ->where('user_id', $this->integer('user_id'))
                ->select('project_id'))
            ->exists();

        if (!$assigned) {
            $validator->errors()->add('project_id', __('The member is not assigned to that project.'));

            return;
        }

        if ($this->taskId() === null) {
            return;
        }

        $taskBelongsToProject = Task::query()
            ->whereKey($this->taskId())
            ->where('project_id', $this->projectId())
            ->offered()
            ->exists();

        if (!$taskBelongsToProject) {
            $validator->errors()->add('task_id', __('The task does not belong to that project.'));
        }
    }
}
