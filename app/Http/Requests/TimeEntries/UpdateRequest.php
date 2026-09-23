<?php

declare(strict_types = 1);

namespace App\Http\Requests\TimeEntries;

use App\Http\Requests\TimeEntries\Concerns\ValidatesEntryWindow;
use App\Models\TimeEntry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateRequest extends FormRequest
{
    use ValidatesEntryWindow;

    public function authorize(): bool
    {
        return $this->entry()->user_id === $this->user()->id;
    }

    #[\Override]
    protected function failedAuthorization(): never
    {
        abort(404);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            ...$this->entryRules(),
            'version' => ['required', 'string'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $entry = $this->entry();

            if ($entry->isRunning()) {
                $validator->errors()->add('ended_at', __('An entry that is still running cannot be edited.'));

                return;
            }

            $this->validateRange($validator, $entry);
            $this->validateProjectAndTask($validator);
        });
    }

    public function entry(): TimeEntry
    {
        /** @var TimeEntry $entry */
        $entry = $this->route('timeEntry');

        return $entry;
    }
}
