<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Enums\TimeboxCountMode;
use App\Enums\TimeboxLimitAction;
use App\Models\Timebox;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveTimeboxRequest extends TaskTimeboxRequest
{
    public const string ALREADY_EXISTS = 'This task already has a timebox.';

    private const int MAX_TODAY_SECONDS = 86_400;

    private const int MAX_ALL_TIME_SECONDS = 3_600_000;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $maxSeconds = $this->enum('counts', TimeboxCountMode::class) === TimeboxCountMode::AllTime
            ? self::MAX_ALL_TIME_SECONDS
            : self::MAX_TODAY_SECONDS;

        return [
            'limit_seconds'     => ['required', 'integer', 'min:60', 'multiple_of:60', "max:{$maxSeconds}"],
            'counts'            => ['required', Rule::enum(TimeboxCountMode::class)],
            'on_limit'          => ['required', Rule::enum(TimeboxLimitAction::class)],
            'warn_before_limit' => ['required', 'boolean'],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->routeIs('api.organizations.tasks.timebox.store') && $this->hasTimebox()) {
                    $validator->errors()->add('task_id', __(self::ALREADY_EXISTS));
                }
            },
        ];
    }

    private function hasTimebox(): bool
    {
        return Timebox::query()
            ->whereBelongsTo($this->task())
            ->where('user_id', $this->user()->id)
            ->exists();
    }
}
