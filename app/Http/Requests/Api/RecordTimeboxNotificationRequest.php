<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Enums\TimeboxNotificationKind;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RecordTimeboxNotificationRequest extends TaskTimeboxRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(TimeboxNotificationKind::class)],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->enum('kind', TimeboxNotificationKind::class) === TimeboxNotificationKind::Warning && !$this->timebox()->warn_before_limit) {
                    $validator->errors()->add('kind', __('This timebox has no 10-minute warning.'));
                }
            },
        ];
    }

    public function kind(): TimeboxNotificationKind
    {
        return TimeboxNotificationKind::from($this->string('kind')->value());
    }
}
